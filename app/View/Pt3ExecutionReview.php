<?php

namespace App\View;

use App\Models\BoqItem;
use App\Models\Lop;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class Pt3ExecutionReview
{
    public const MITRA_STAGES = ['persiapan_instalasi', 'instalasi', 'pengukuran', 'finishing'];

    private const FILE_PHASES = ['before' => 'Before', 'progress' => 'Progress', 'after' => 'After'];

    private readonly Collection $evidences;

    public function __construct(
        Collection $evidences,
        private readonly array $mobile = [],
    ) {
        $this->evidences = collect($evidences->all())->keyBy('id_evidence');
    }

    public function preparation(): array
    {
        $groups = $this->evidences->groupBy(self::stepperStage(...), preserveKeys: true);
        $delivery = $groups->get('delivery', collect());
        $mos = $groups->get('mos', collect());

        return [
            'delivery' => $delivery,
            'mos' => $mos,
            'history' => $this->evidences->except($delivery->keys()->merge($mos->keys())->all())->groupBy('evidence_type'),
        ];
    }

    public static function stepperStates(Collection $evidences, ?string $stage, bool $isGolive): array
    {
        $groups = $evidences->groupBy(self::stepperStage(...));
        $delivery = $groups->get('delivery', collect());
        $mos = $groups->get('mos', collect());
        $position = $isGolive ? 6 : match ($stage) {
            'instalasi' => 1,
            'pengukuran' => 2,
            'finishing' => 3,
            'fi_ogp_golive' => 5,
            default => 0,
        };

        return [
            'persiapan_instalasi' => self::evidenceState(
                $delivery->concat($mos),
                $delivery->isNotEmpty() && $mos->isNotEmpty(),
            ),
            'instalasi' => self::evidenceState(
                $groups->get('instalasi', collect()),
                $position > 1 && $groups->has('instalasi'),
            ),
            'pengukuran' => self::evidenceState($groups->get('pengukuran', collect()), $position > 2),
            'finishing' => self::evidenceState($groups->get('finishing', collect()), $position > 3),
            'fi_ogp_golive' => $position > 4 ? 'approved' : 'incomplete',
            'golive' => $isGolive ? 'approved' : 'incomplete',
        ];
    }

    public static function mitraProgress(Lop $lop, Collection $evidences): array
    {
        $stage = $lop->status_progress;
        if (in_array($stage, ['hold', 'drop'], true)) {
            $stage = $lop->status_progress_before_hold ?? $stage;
        }

        $states = self::stepperStates(
            $evidences->filter(fn ($file) => $file->lop_id === null || (int) $file->lop_id === (int) $lop->getKey()),
            $stage,
            $lop->is_golive || $lop->status_progress === 'golive',
        );
        $completed = count(array_filter(self::MITRA_STAGES, fn ($step) => $states[$step] === 'approved'));

        return [
            'states' => $states,
            'completed' => $completed,
            'percent' => intdiv(100 * $completed, count(self::MITRA_STAGES)),
            'complete' => $completed === count(self::MITRA_STAGES),
        ];
    }

    public static function evidenceState(Collection $evidences, bool $complete): string
    {
        return match (true) {
            $evidences->contains('status', 'rejected') => 'rejected',
            $evidences->contains(fn ($file) => $file->status !== 'approved') => 'pending',
            $complete => 'approved',
            default => 'incomplete',
        };
    }

    public static function stepperStatusLabel(string $state): string
    {
        return match ($state) {
            'approved' => 'Disetujui',
            'pending' => 'Menunggu review',
            'rejected' => 'Eviden ditolak',
            default => 'Belum selesai',
        };
    }

    private static function stepperStage(object $file): string
    {
        return match (true) {
            $file->evidence_type === 'material_delivery' && $file->stage !== 'perizinan' => 'delivery',
            $file->evidence_type === 'mos' && in_array($file->stage, ['persiapan', 'persiapan_instalasi'], true) => 'mos',
            default => (string) $file->stage,
        };
    }

    public function installation(BoqItem $boq, int $page): array
    {
        $category = strtoupper(trim((string) ($boq->designatorData ?? $boq->designatorDataByCode)?->progress_category));
        $perUnit = in_array($category, ['TIANG', 'ODP'], true);
        $qty = (float) $boq->quantity_plan;
        $volume = $qty > 0 && $qty <= PHP_INT_MAX / 3 && floor($qty) === $qty ? (int) $qty : 0;
        $files = $this->evidences->where('boq_item_id', $boq->getKey());
        if (! $perUnit) {
            return ['category' => $category, 'perUnit' => false, 'history' => $files->where('evidence_type', 'progress_boq')];
        }

        $mapping = $this->mobile['installation_slots'][$boq->getKey()] ?? [];
        $approvedCount = 0;
        $receivedCount = 0;
        $mappedIds = [];
        $photosBySlot = [];
        foreach ($mapping as $number => $phases) {
            if (! is_int($number) || $number < 1 || $number > $volume) {
                continue;
            }
            foreach (array_keys($this->phases($category, $number, $volume)) as $phase) {
                $photos = $files->only($phases[$phase] ?? [])->reject(fn ($file, $id) => isset($mappedIds[$id]));
                if ($photos->isNotEmpty()) {
                    $receivedCount++;
                    $approvedCount += (int) $photos->every(fn ($photo) => $photo->status === 'approved');
                    $mappedIds += $photos->all();
                    $photosBySlot[$number][$phase] = $photos;
                }
            }
        }

        $perPage = 15;
        $page = max(1, min($page, (int) ceil($volume / $perPage)));
        $first = ($page - 1) * $perPage + 1;
        $units = [];
        for ($number = $first; $number <= min($volume, $first + $perPage - 1); $number++) {
            $units[$number] = collect($this->phases($category, $number, $volume))
                ->map(fn ($label, $phase) => ['label' => $label, 'files' => $photosBySlot[$number][$phase] ?? collect()]);
        }

        return [
            'category' => $category,
            'perUnit' => true,
            'volume' => $volume,
            'total' => $category === 'ODP' ? 3 * $volume : $volume + 2 * min(2, $volume),
            'received' => $receivedCount,
            'approved' => $approvedCount,
            'units' => new LengthAwarePaginator($units, $volume, $perPage, $page, [
                'path' => url()->current(), 'pageName' => 'unit_page', 'query' => ['boq_item' => $boq->getKey()],
            ]),
            'history' => $files->except(array_keys($mappedIds)),
        ];
    }

    public function labeling(Collection $boq): array
    {
        $selection = $this->mobile['labeling'] ?? null;
        $files = $this->evidences;
        $groups = collect();
        if (($selection['decision'] ?? null) === 'selected') {
            $groups = $boq->keyBy('id_boq')->only(array_keys($selection['items'] ?? []))
                ->map(fn ($item) => [
                    'item' => $item,
                    'files' => $files->only($selection['items'][$item->getKey()])->where('boq_item_id', $item->getKey()),
                ]);
        }

        return [
            'notRequired' => ($selection['decision'] ?? null) === 'not_required' && empty($selection['items']),
            'groups' => $groups,
            'history' => $files->except($groups->flatMap(fn ($group) => $group['files']->keys())->all())->groupBy('boq_item_id'),
        ];
    }

    private function phases(string $category, int $number, int $volume): array
    {
        return $category === 'ODP' || $number === 1 || $number === $volume
            ? self::FILE_PHASES
            : ['evidence' => 'Eviden Pemasangan'];
    }
}
