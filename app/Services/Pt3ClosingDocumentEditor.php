<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\BoqSurveyRound;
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

    public function redesignBoq(Lop $lop): Collection
    {
        if (! app(DatabaseSchemaInspector::class)->hasTables(['boq_survey_rounds', 'boq_survey_round_items'])) {
            return collect();
        }

        $round = BoqSurveyRound::where('lop_id', $lop->getKey())->where('status', 'completed')
            ->latest('round_number')->first();

        return $round?->redesign_required
            ? $round->items()->orderBy('designator')->get(['designator', 'item_name', 'unit', 'quantity_survey as volume'])
            : collect();
    }

    public function bautSignature(?Pt3ClosingDocument $baut): ?string
    {
        if (! $baut?->generated_path || ! $baut->generated_at || ! Storage::disk('local')->exists($baut->generated_path)) {
            return null;
        }

        if ($baut->generated_photos !== null) {
            return hash('sha256', $baut->generated_path);
        }

        // Older final files kept their attachment selections on the editor record.
        if ($baut->updated_at?->gt($baut->generated_at)) {
            return null;
        }

        return hash('sha256', $baut->generated_path.'|'.json_encode($baut->photos ?? [], JSON_THROW_ON_ERROR));
    }

    public function orderedBautPhotos(?Pt3ClosingDocument $baut, ?array $order = null): ?array
    {
        $photos = $baut?->generated_photos ?? $baut?->photos ?? [];
        if ($order === null) {
            return $photos;
        }

        $byId = collect($photos)->keyBy('id');
        if ($byId->keys()->sort()->values()->all() !== collect($order)->sort()->values()->all()) {
            return null;
        }

        return array_map(fn (string $id) => $byId->get($id), $order);
    }

    public function save(User $actor, Lop $lop, string $kind, array $data): void
    {
        $disk = Storage::disk('local');
        $isBaut = $kind === 'baut';
        $generate = $data['intent'] === 'generate';
        $existing = $this->document($lop, $kind);
        $this->checkRevision($existing, $data['revision']);
        $oldPhotos = collect($existing?->photos ?? [])->keyBy('id');
        $baut = $isBaut ? null : $this->document($lop, 'baut');
        $bautSignature = $this->bautSignature($baut);
        $lactOrder = $data['photo_order'] ?? null;
        $lactPhotos = $isBaut ? [] : $this->orderedBautPhotos($baut, $lactOrder);
        if (! $isBaut && (($generate && $bautSignature === null)
            || (($generate || $lactOrder !== null) && $bautSignature !== ($data['baut_signature'] ?? null))
            || $lactPhotos === null)) {
            throw ValidationException::withMessages(['photo_order' => 'Lampiran BAUT belum siap atau telah diperbarui. Periksa BAUT final dan buka ulang editor LACT.']);
        }
        $fields = $data['fields'];
        $directory = 'closing/pt3/'.$lop->getKey().'/word/'.$kind;
        $createdPaths = [];
        $generatedPath = null;

        try {
            $photos = $isBaut
                ? $this->preparePhotos($lop, $data['photos'] ?? [], $oldPhotos->all(), $directory, $createdPaths)
                : ['stored' => array_map(fn (array $photo) => ['id' => $photo['id']], $lactPhotos), 'groups' => []];
            $generatedPhotos = $isBaut && $generate ? $this->snapshotPhotos($photos, $directory, $createdPaths) : null;
            if ($generate) {
                $generatedPath = $directory.'/'.Str::uuid().'.docx';
                $createdPaths[] = $generatedPath;
                if (! $disk->makeDirectory($directory)) {
                    throw new RuntimeException('Folder dokumen tidak dapat dibuat.');
                }
                $groups = $isBaut ? $this->snapshotGroups($generatedPhotos) : $this->snapshotGroups($lactPhotos, $lop);
                $this->generator->generate($disk->path($generatedPath), $kind, $lop, $fields, $this->boq($lop), $groups,
                    $isBaut ? null : $this->redesignBoq($lop));
            }

            DB::transaction(function () use ($actor, $lop, $kind, $data, $fields, $photos, $generatedPath, $generatedPhotos, $baut, $bautSignature): void {
                $this->closing->eligibleLops($actor, 'pt3')->lockForUpdate()->findOrFail($lop->getKey());
                if ($lop->closing()->whereNotNull('rekon_at')->exists()) {
                    throw ValidationException::withMessages(['revision' => 'Closing sudah selesai. Dokumen final tersedia untuk diunduh.']);
                }
                if ($kind === 'lact' && $this->bautSignature($this->document($lop, 'baut')) !== $bautSignature) {
                    throw ValidationException::withMessages(['photos' => 'BAUT telah diperbarui. Buka ulang editor LACT.']);
                }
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
                    $document->fill([
                        'generated_path' => $generatedPath,
                        'generated_at' => now(),
                        'generated_photos' => $generatedPhotos,
                        'baut_source_path' => $baut?->generated_path,
                    ]);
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
        if ($generatedPath !== null) {
            $obsolete = array_merge($obsolete, array_column($existing?->generated_photos ?? [], 'path'));
            if ($existing?->generated_path) {
                $obsolete[] = $existing->generated_path;
            }
        }
        if ($isBaut) {
            $disk->delete($obsolete);
        } elseif ($generatedPath !== null && $existing?->generated_path) {
            $disk->delete($existing->generated_path);
        }
    }

    private function snapshotPhotos(array $photos, string $directory, array &$createdPaths): array
    {
        $disk = Storage::disk('local');
        $snapshots = [];
        foreach ($photos['groups'] as $group) {
            foreach ($group as $photo) {
                $path = $directory.'/attachments/'.$photo['id'].'.'.pathinfo($photo['absolute'], PATHINFO_EXTENSION);
                $stream = fopen($photo['absolute'], 'rb');
                if ($stream === false) {
                    throw ValidationException::withMessages(['photos' => 'Foto BAUT tidak dapat disalin ke lampiran final.']);
                }
                try {
                    $createdPaths[] = $path;
                    if (! $disk->put($path, $stream)) {
                        throw ValidationException::withMessages(['photos' => 'Foto lampiran final BAUT gagal disimpan.']);
                    }
                } finally {
                    fclose($stream);
                }
                $snapshots[] = [
                    'id' => $photo['id'],
                    'category' => $photo['category'],
                    'caption' => $photo['caption'],
                    'path' => $path,
                ];
            }
        }

        return $snapshots;
    }

    private function snapshotGroups(array $photos, ?Lop $lop = null): array
    {
        $disk = Storage::disk('local');
        $public = Storage::disk('public');
        $ids = array_values(array_unique(array_filter(array_column($photos, 'evidence_id'))));
        $evidence = $lop && $ids ? $this->photoEvidence($lop)->whereKey($ids)->pluck('file_path', 'id_evidence') : collect();
        $groups = [];
        foreach ($photos as $photo) {
            $evidencePath = $evidence->get($photo['evidence_id'] ?? null);
            $absolute = isset($photo['path']) ? $disk->path($photo['path']) : ($evidencePath ? $public->path($evidencePath) : null);
            if (! $absolute || ! is_file($absolute)) {
                throw ValidationException::withMessages(['photo_order' => 'Salah satu foto BAUT tidak tersedia. Periksa lampiran BAUT sebelum membuat LACT.']);
            }
            $groups[$photo['category']][] = $photo + ['absolute' => $absolute];
        }

        return $groups;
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
