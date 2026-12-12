<?php

namespace App\Services;

use App\Models\Lop;
use Illuminate\Support\Collection;

final class Pt3FinishingLabeling
{
    private Collection $photos;

    public readonly Collection $filesByItem;

    public function __construct(public readonly ?array $selectedIds, Collection $evidences)
    {
        $this->photos = $evidences->where('stage', 'finishing');
        $this->filesByItem = $this->photos->where('evidence_type', 'final_boq')->whereIn('boq_item_id', $selectedIds ?? [])->groupBy('boq_item_id');
    }

    public static function editable(Lop $lop): bool
    {
        return ! $lop->is_golive && in_array($lop->status_progress, ['pengukuran', 'finishing'], true);
    }

    public function selectionMatches(Collection $items): bool
    {
        return $this->selectedIds !== null && collect($this->selectedIds)->diff($items->pluck('id_boq'))->isEmpty();
    }

    public function readyForReview(): bool
    {
        return $this->selectedIds !== null && collect($this->selectedIds)->every(fn ($id) => $this->filesByItem->get($id, collect())
            ->whereIn('status', ['pending', 'approved'])->isNotEmpty());
    }

    public function state(): string
    {
        if ($this->selectedIds === null) {
            return 'incomplete';
        }

        $selectedPhotos = $this->filesByItem->collapse();
        $complete = $this->filesByItem->count() === count($this->selectedIds);

        if (! $complete && ! $selectedPhotos->contains('status', 'rejected')) {
            return 'incomplete';
        }

        return Pt3InstallationPreparation::evidenceState($selectedPhotos, $complete);
    }

    public function history(): Collection
    {
        return $this->photos->reject(fn ($file) => $file->evidence_type === 'final_boq'
            && in_array((int) $file->boq_item_id, $this->selectedIds ?? [], true));
    }

    public function reviewSelection(): ?array
    {
        if ($this->selectedIds === null) {
            return null;
        }

        return [
            'decision' => $this->selectedIds === [] ? 'not_required' : 'selected',
            'items' => collect($this->selectedIds)->mapWithKeys(fn ($id) => [
                $id => $this->filesByItem->get($id, collect())->pluck('id_evidence')->all(),
            ])->all(),
        ];
    }
}
