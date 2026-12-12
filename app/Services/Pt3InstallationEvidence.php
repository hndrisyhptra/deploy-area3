<?php

namespace App\Services;

use App\Models\BoqItem;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class Pt3InstallationEvidence
{
    public readonly string $category;

    public readonly ?int $volume;

    public readonly ?int $total;

    private Collection $slots;

    private Collection $history;

    public function __construct(BoqItem $item, Collection $files, array $mobileSlots = [])
    {
        $this->category = strtoupper(trim((string) ($item->designatorData?->progress_category
            ?? $item->designatorDataByCode?->progress_category)));
        $qty = (float) $item->quantity_plan;
        $this->volume = $qty >= 0 && $qty < PHP_INT_MAX / 3 && floor($qty) === $qty ? (int) $qty : null;
        $this->total = match (true) {
            ! $this->perUnit(), $this->volume === null => null,
            $this->category === 'ODP' => 3 * $this->volume,
            default => $this->volume + 2 * min(2, $this->volume),
        };

        $this->slots = collect();
        $unmapped = $files->keyBy('id_evidence');
        if ($this->perUnit()) {
            foreach ($unmapped as $id => $file) {
                $unit = (int) ($file->installation_unit ?? 0);
                $phase = $file->installation_phase ?? '';
                if (isset($this->phases($unit)[$phase])) {
                    $this->addPhoto($unit, $phase, $file);
                    $unmapped->forget($id);
                }
            }

            foreach ($mobileSlots as $unit => $phases) {
                if (! is_int($unit)) {
                    continue;
                }
                foreach (array_keys($this->phases($unit)) as $phase) {
                    foreach ($unmapped->only($phases[$phase] ?? []) as $id => $file) {
                        $this->addPhoto($unit, $phase, $file);
                        $unmapped->forget($id);
                    }
                }
            }
        }
        $this->history = $unmapped;
    }

    public function perUnit(): bool
    {
        return $this->volume !== 0 && in_array($this->category, ['TIANG', 'ODP'], true);
    }

    public function phases(int $unit): array
    {
        if (! $this->perUnit() || $unit < 1 || $unit > $this->volume) {
            return [];
        }

        return $this->category === 'ODP' || $unit === 1 || $unit === $this->volume
            ? ['before' => 'Before', 'progress' => 'Progress', 'after' => 'After']
            : ['evidence' => 'Eviden Pemasangan'];
    }

    private function addPhoto(int $unit, string $phase, object $file): void
    {
        $key = $unit.':'.$phase;
        if (! $this->slots->has($key)) {
            $this->slots->put($key, collect());
        }
        $this->slots->get($key)->put($file->id_evidence, $file);
    }

    public function received(): int
    {
        return $this->countReceived(['pending', 'approved', 'rejected']);
    }

    public function approved(): int
    {
        return $this->slots->filter(fn (Collection $files) => $files->every(
            fn ($file) => $file->status === 'approved',
        ))->count();
    }

    private function countReceived(array $statuses): int
    {
        return $this->slots->filter(fn (Collection $files) => $files->whereIn('status', $statuses)->isNotEmpty())->count();
    }

    public function submitted(bool $forReview = false): bool
    {
        $statuses = $forReview ? ['pending', 'approved'] : ['pending', 'approved', 'rejected'];
        if (! $this->perUnit()) {
            return $this->history->whereIn('status', $statuses)->isNotEmpty();
        }

        return $this->total !== null && $this->countReceived($statuses) === $this->total;
    }

    public function hasRejected(): bool
    {
        return $this->slots->contains(fn (Collection $files) => $files->contains('status', 'rejected'));
    }

    public function approvedForClose(): bool
    {
        return ! $this->perUnit() || ($this->total !== null && $this->approved() === $this->total);
    }

    public function history(): Collection
    {
        return $this->history;
    }

    public function photoCounts(): Collection
    {
        return $this->slots->flatten(1)->countBy('status');
    }

    public function units(int $page, int $itemId, ?string $status = null): LengthAwarePaginator
    {
        $perPage = 15;
        $volume = $this->volume ?? 0;
        $matchingUnits = $status === null ? null : $this->slots
            ->filter(fn (Collection $files) => $files->contains('status', $status))
            ->keys()->map(fn (string $key) => (int) $key)->unique()->sort()->values();
        $total = $matchingUnits?->count() ?? $volume;
        $page = max(1, min($page, (int) ceil($total / $perPage)));
        $offset = ($page - 1) * $perPage;
        $numbers = $matchingUnits?->slice($offset, $perPage) ?? ($volume > 0 ? range($offset + 1, min($volume, $offset + $perPage)) : []);
        $units = [];
        foreach ($numbers as $unit) {
            $units[$unit] = collect($this->phases($unit))
                ->map(fn ($label, $phase) => ['label' => $label, 'files' => $this->slots->get($unit.':'.$phase, collect())]);
        }

        $query = ['boq_item' => $itemId] + ($status === null ? [] : ['foto' => $status]);

        return new LengthAwarePaginator($units, $total, $perPage, $page, [
            'path' => url()->current(), 'pageName' => 'unit_page', 'query' => $query,
        ]);
    }
}
