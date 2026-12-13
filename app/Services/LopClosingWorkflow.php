<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\LopClosing;
use App\Models\Pt2Lop;
use App\Models\Pt2Project;
use App\Models\Pt3ClosingDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class LopClosingWorkflow
{
    public function __construct(private readonly AdminTifAreaScope $areaScope) {}

    public static function isGolive(Lop|Pt2Lop $lop): bool
    {
        return $lop->is_golive || $lop->status_progress === 'golive'
            || ($lop instanceof Pt2Lop && $lop->sdi_approval_status === 'approved');
    }

    public static function lopColumn(string $type): string
    {
        return $type === 'pt3' ? 'lop_id' : 'pt2_lop_id';
    }

    public static function constrainGolive(Builder $query): void
    {
        $pt2 = $query->getModel() instanceof Pt2Lop;
        $query->where(fn (Builder $lop) => $lop->where('is_golive', true)->orWhere('status_progress', 'golive')
            ->when($pt2, fn (Builder $pt2Lop) => $pt2Lop->orWhere('sdi_approval_status', 'approved')));
    }

    public function eligibleLops(User $user, string $type): Builder
    {
        $pt2 = $type === 'pt2';
        $query = $pt2 ? Pt2Lop::query() : Lop::query();
        self::constrainGolive($query);

        if (in_array($user->role, ['admin_tif', 'waspang_tif'], true)) {
            $this->areaScope->apply($query, $user, $query->getModel()->getTable(), $pt2, includeWaspang: true);
        } elseif ($pt2 && in_array($user->role, ['waspang', 'teknisi'], true)) {
            $query->whereHas('assignment', fn (Builder $record) => $record->where('teknisi_id', $user->getKey()));
        } elseif ($user->role === 'waspang') {
            $hasPreparation = app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations');
            $preparation = DB::table('pt3_preparations')->selectRaw('1')->whereColumn('pt3_preparations.lop_id', 'lops.id_lop');
            $query->where(fn (Builder $owned) => $owned
                ->when($hasPreparation, fn (Builder $prepared) => $prepared
                    ->whereExists((clone $preparation)->where('mitra_id', $user->getKey())->where('review_status', 'assigned')))
                ->orWhere(fn (Builder $legacy) => $legacy->when($hasPreparation, fn (Builder $query) => $query->whereNotExists($preparation))
                    ->whereHas('project.assignments', fn (Builder $records) => $records->where('waspang_id', $user->getKey()))
                    ->whereNotExists(DB::table('lops as sibling')->selectRaw('1')
                        ->whereColumn('sibling.project_id', 'lops.project_id')->whereColumn('sibling.id_lop', '!=', 'lops.id_lop'))));
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public function advance(User $actor, string $type, int $id, string $step, ?UploadedFile $file): void
    {
        abort_unless(in_array($actor->role, match ($step) {
            'request' => ['waspang', 'teknisi'],
            'appointment' => ['admin_tif'],
            default => isset(LopClosing::VERIFICATIONS[$step]) ? ['waspang_tif'] : [],
        }, true), 403);

        $path = null;
        try {
            DB::transaction(function () use ($actor, $type, $id, $step, $file, &$path): void {
                $lop = $this->eligibleLops($actor, $type)->lockForUpdate()->findOrFail($id);
                $column = self::lopColumn($type);
                $closing = LopClosing::where($column, $lop->getKey())->first() ?? new LopClosing;

                if ($closing->nextStep() !== $step) {
                    throw ValidationException::withMessages(['closing' => 'Tahap Closing sudah berubah. Muat ulang halaman sebelum melanjutkan.']);
                }
                if ($step === 'rekon' && ($issue = $this->reconciliationIssue($lop))) {
                    throw ValidationException::withMessages(['closing' => $issue]);
                }

                if ($file) {
                    $path = $file->store("closing/{$type}/{$id}/{$step}", 'local');
                    if ($path === false) {
                        throw ValidationException::withMessages(['document' => 'Berkas gagal disimpan. Silakan coba kembali.']);
                    }
                }

                $closing->forceFill([
                    $column => $lop->getKey(),
                    $step.'_at' => now(),
                    $step.'_by' => $actor->getKey(),
                    $step.'_path' => $path,
                ])->save();

                ProjectActivityService::log([
                    'project_id' => $lop instanceof Pt2Lop ? $lop->pt2_project_id : $lop->project_id,
                    'lop_id' => $lop->getKey(),
                    'user_id' => $actor->getKey(),
                    'activity_type' => 'closing_'.$step.($type === 'pt2' ? '_pt2' : ''),
                    'title' => self::activityTitle($step),
                    'stage' => 'closing',
                ]);
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function reconciliationIssue(Lop|Pt2Lop $lop): ?string
    {
        if ($lop instanceof Lop) {
            $lop->loadMissing('pt3ClosingDocuments:lop_id,kind,generated_path,baut_source_path,generated_at');
            $documents = $lop->pt3ClosingDocuments->keyBy('kind');
            $baut = $documents->get('baut');
            $lact = $documents->get('lact');
            $disk = Storage::disk('local');
            if ($baut?->generated_path && $lact?->generated_path
                && $disk->exists($baut->generated_path) && $disk->exists($lact->generated_path)) {
                return $lact->baut_source_path === $baut->generated_path ? null
                    : 'Buat ulang LACT agar memakai lampiran dari BAUT final terbaru.';
            }
        } else {
            $lop->loadMissing(['finalBautDocument', 'finalLactDocument']);
            $disk = Storage::disk('public');
            $baut = $lop->finalBautDocument?->generated_file_path;
            $lact = $lop->finalLactDocument?->generated_file_path;
            if ($baut && $lact && $disk->exists($baut) && $disk->exists($lact)) {
                return (int) $lop->finalLactDocument->baut_source_id === (int) $lop->finalBautDocument->getKey()
                    ? null : 'Buat ulang LACT agar memakai lampiran dari BAUT final terbaru.';
            }
        }

        return 'Generate BAUT dan LACT final untuk LOP ini sebelum menyelesaikan Rekon BAUT.';
    }

    public function wordActions(Lop|Pt2Lop $lop, LopClosing $closing, bool $canEdit): array
    {
        if (! $closing->ut_at) {
            return [];
        }
        $canEdit = $canEdit && $closing->rekon_at === null;
        if ($lop instanceof Lop) {
            $lop->loadMissing('pt3ClosingDocuments:lop_id,kind,generated_path,baut_source_path,generated_at');

            return Pt3ClosingDocument::actions($lop->getKey(), $canEdit, $lop->pt3ClosingDocuments);
        }

        $lop->loadMissing(['finalBautDocument', 'finalLactDocument', 'project:id_pt2_project,program']);
        $category = $lop->project?->program === Pt2Project::PROGRAM_UNTSEL ? 'pt2_untsel' : 'pt2';
        $actions = [];
        foreach (['baut' => $lop->finalBautDocument, 'lact' => $lop->finalLactDocument] as $kind => $document) {
            if ($canEdit || $document?->generated_file_path) {
                $actions[] = [
                    'kind' => strtoupper($kind),
                    'title' => Pt3ClosingDocument::TITLES[$kind],
                    'editUrl' => $canEdit ? route('admin.pt2.'.$kind.'.editor', $lop->getKey()) : null,
                    'downloadUrl' => $document?->generated_file_path
                        ? route('result-files.file', [$kind, $category, $document->getKey()]) : null,
                    'generatedAt' => $document?->generated_at?->format('d M Y H:i'),
                ];
            }
        }

        return $actions;
    }

    public function authorizePt2WordEditor(User $actor, Pt2Lop $lop): void
    {
        if (! app(DatabaseSchemaInspector::class)->hasTable('lop_closings')) {
            abort_if($actor->role === 'waspang_tif', 404);

            return;
        }
        if ($actor->role === 'waspang_tif') {
            $this->eligibleLops($actor, 'pt2')->findOrFail($lop->getKey());
            abort_unless(LopClosing::where('pt2_lop_id', $lop->getKey())->whereNotNull('ut_at')->exists(), 404);
        }
        abort_if(LopClosing::where('pt2_lop_id', $lop->getKey())->whereNotNull('rekon_at')->exists(), 403);
    }

    private static function activityTitle(string $step): string
    {
        return match ($step) {
            'request' => 'Permintaan Uji Terima Diajukan',
            'appointment' => 'Permintaan Uji Terima Disetujui',
            'ct' => 'LOP Lolos Commissioning Test',
            'ut' => 'LOP Lolos Uji Terima',
            'lact' => 'LACT Selesai',
            'rekon' => 'Rekon BAUT Selesai',
        };
    }
}
