<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\Evidence;
use App\Models\Lop;
use App\Models\LopClosing;
use App\Models\Pt3ClosingDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class Pt3ClosingDocumentEditor
{
    public function __construct(
        private readonly LopClosingWorkflow $closing,
        private readonly Pt3ClosingDocumentGenerator $generator,
    ) {}

    public function visibleLop(User $user, int $id): Lop
    {
        $lop = $this->closing->eligibleLops($user, 'pt3')->findOrFail($id);
        abort_unless($lop->closing()->whereNotNull('ut_at')->exists(), 404);

        return $lop;
    }

    public function defaults(Lop $lop, LopClosing $closing, string $kind): array
    {
        $partner = $lop->preparation?->mitra?->mitra_name;
        $order = array_filter([$lop->no_sp, $lop->tgl_sp]);

        return [
            'project' => $lop->project?->project_name ?: $lop->lop_name,
            'order' => implode(', ', $order),
            'mitra' => $partner ?: $lop->mitra_name,
            'place' => $lop->branch,
            'date' => ($kind === 'lact' ? $closing->ct_at : $closing->ut_at)?->toDateString(),
        ];
    }

    public function photoEvidence(Lop $lop): Builder
    {
        return $this->lopRows(Evidence::query(), $lop)->where('status', 'approved')
            ->where(fn (Builder $images) => $images->whereRaw('LOWER(file_path) LIKE ?', ['%.jpg'])
                ->orWhereRaw('LOWER(file_path) LIKE ?', ['%.jpeg'])
                ->orWhereRaw('LOWER(file_path) LIKE ?', ['%.png'])
                ->orWhereRaw('LOWER(file_path) LIKE ?', ['%.webp']));
    }

    public function document(Lop $lop, string $kind): ?Pt3ClosingDocument
    {
        return Pt3ClosingDocument::where('lop_id', $lop->getKey())->where('kind', $kind)->first();
    }

    public function boq(Lop $lop): Collection
    {
        return $this->lopRows(BoqItem::query(), $lop)->orderBy('designator')->orderBy('id_boq')
            ->get(['designator', 'item_name', 'unit', 'quantity_plan', 'quantity_actual']);
    }

    public function save(User $actor, Lop $lop, string $kind, array $data): void
    {
        $disk = Storage::disk('local');
        $existing = $this->document($lop, $kind);
        $this->checkRevision($existing, $data['revision']);
        $oldPhotos = collect($existing?->photos ?? [])->keyBy('id');
        $fields = $data['fields'];
        $directory = 'closing/pt3/'.$lop->getKey().'/word/'.$kind;
        $createdPaths = [];
        $generatedPath = null;

        try {
            $photos = $this->preparePhotos($lop, $data['photos'] ?? [], $oldPhotos->all(), $directory, $createdPaths);
            $generate = $data['intent'] === 'generate';
            if ($generate) {
                $generatedPath = $directory.'/'.Str::uuid().'.docx';
                $createdPaths[] = $generatedPath;
                if (! $disk->makeDirectory($directory)) {
                    throw new RuntimeException('Folder dokumen tidak dapat dibuat.');
                }
                $this->generator->generate($disk->path($generatedPath), $kind, $lop, $fields, $this->boq($lop), $photos['groups']);
            }

            DB::transaction(function () use ($actor, $lop, $kind, $data, $fields, $photos, $generatedPath): void {
                $this->closing->eligibleLops($actor, 'pt3')->lockForUpdate()->findOrFail($lop->getKey());
                $document = $this->document($lop, $kind) ?? new Pt3ClosingDocument;
                $this->checkRevision($document, $data['revision']);
                $document->fill([
                    'lop_id' => $lop->getKey(),
                    'kind' => $kind,
                    'field_values' => $fields,
                    'photos' => $photos['stored'],
                    'revision' => (int) $data['revision'] + 1,
                    'updated_by' => $actor->getKey(),
                ]);
                if ($generatedPath !== null) {
                    $document->fill(['generated_path' => $generatedPath, 'generated_at' => now()]);
                }
                $document->save();

                if ($generatedPath !== null) {
                    ProjectActivityService::log([
                        'project_id' => $lop->project_id,
                        'lop_id' => $lop->getKey(),
                        'user_id' => $actor->getKey(),
                        'activity_type' => 'closing_pt3_'.$kind.'_generated',
                        'title' => 'Dokumen '.strtoupper($kind).' PT3 Dibuat',
                        'stage' => 'closing',
                    ]);
                }
            }, 3);
        } catch (Throwable $error) {
            $disk->delete($createdPaths);

            throw $error;
        }

        $current = array_column($photos['stored'], 'path');
        $obsolete = array_diff(array_column($oldPhotos->all(), 'path'), $current);
        if ($generatedPath !== null && $existing?->generated_path) {
            $obsolete[] = $existing->generated_path;
        }
        $disk->delete($obsolete);
    }

    private function preparePhotos(Lop $lop, array $photos, array $oldPhotos, string $directory, array &$createdPaths): array
    {
        $ids = array_filter(array_column($photos, 'evidence_id'));
        $evidence = $ids ? $this->photoEvidence($lop)->whereKey(array_unique($ids))->pluck('file_path', 'id_evidence') : collect();
        $stored = [];
        $groups = [];
        foreach ($photos as $photo) {
            $id = (string) Str::uuid();
            $evidenceId = $photo['evidence_id'] ?? null;
            $existing = $oldPhotos[$photo['retained'] ?? ''] ?? [];
            $path = null;
            $name = null;
            if (! empty($photo['file'])) {
                $path = $photo['file']->store($directory.'/photos', 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['photos' => 'Foto tambahan gagal disimpan.']);
                }
                $createdPaths[] = $path;
                $name = mb_substr(basename($photo['file']->getClientOriginalName()), 0, 120);
                $evidenceId = null;
            } elseif ($evidenceId) {
                if (! isset($evidence[$evidenceId])) {
                    throw ValidationException::withMessages(['photos' => 'Salah satu eviden sudah tidak tersedia untuk LOP ini.']);
                }
            } else {
                $path = $existing['path'] ?? null;
                $name = $existing['name'] ?? null;
            }

            $absolute = $path
                ? Storage::disk('local')->path($path)
                : ($evidenceId ? Storage::disk('public')->path($evidence[$evidenceId]) : null);
            if (! $absolute || ! is_file($absolute)) {
                throw ValidationException::withMessages(['photos' => 'Pilih eviden atau unggah foto untuk setiap slot yang ditambahkan.']);
            }

            $entry = [
                'id' => $id,
                'category' => $photo['category'],
                'caption' => $photo['caption'] ?? '',
                'evidence_id' => $evidenceId ? (int) $evidenceId : null,
            ];
            if ($path) {
                $entry += ['path' => $path, 'name' => $name];
            }
            $stored[] = $entry;
            $groups[$entry['category']][] = $entry + ['absolute' => $absolute];
        }

        return ['stored' => $stored, 'groups' => $groups];
    }

    private function checkRevision(?Pt3ClosingDocument $document, int|string $revision): void
    {
        if ((int) $revision !== ($document?->revision ?? 0)) {
            throw ValidationException::withMessages(['revision' => 'Draf sudah diperbarui. Muat ulang halaman agar versi terbaru terlihat.']);
        }
    }

    private function lopRows(Builder $query, Lop $lop): Builder
    {
        return $query->where('project_id', $lop->project_id)
            ->where(function (Builder $rows) use ($lop): void {
                $rows->where('lop_id', $lop->getKey())->orWhere(function (Builder $legacy) use ($lop): void {
                    $legacy->whereNull('lop_id')->whereNotExists(DB::table('lops')
                        ->selectRaw('1')->where('project_id', $lop->project_id)->where('id_lop', '!=', $lop->getKey()));
                });
            });
    }
}
