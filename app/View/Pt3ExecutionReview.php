<?php

namespace App\View;

use App\Models\BoqItem;
use App\Models\Lop;
use App\Services\Pt3FinishingLabeling;
use App\Services\Pt3InstallationEvidence;
use App\Services\Pt3InstallationPreparation;
use Illuminate\Support\Collection;

final class Pt3ExecutionReview
{
    public const MITRA_STAGES = ['persiapan_instalasi', 'instalasi', 'pengukuran', 'finishing'];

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

    public static function stepperStates(Collection $evidences, ?string $stage, bool $isGolive, ?array $labelingIds = null): array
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
            'persiapan_instalasi' => Pt3InstallationPreparation::reviewState($delivery, $mos),
            'instalasi' => Pt3InstallationPreparation::evidenceState(
                $groups->get('instalasi', collect()),
                $position > 1 && $groups->has('instalasi'),
            ),
            'pengukuran' => Pt3InstallationPreparation::evidenceState($groups->get('pengukuran', collect()), $position > 2),
            'finishing' => $labelingIds === null
                ? Pt3InstallationPreparation::evidenceState($groups->get('finishing', collect()), $position > 3)
                : (new Pt3FinishingLabeling($labelingIds, $groups->get('finishing', collect())))->state(),
            'fi_ogp_golive' => $position > 4 ? 'approved' : 'incomplete',
            'golive' => $isGolive ? 'approved' : 'incomplete',
        ];
    }

    public static function mitraProgress(Lop $lop, Collection $evidences, ?array $labelingIds = null): array
    {
        $stage = $lop->status_progress;
        if (in_array($stage, ['hold', 'drop'], true)) {
            $stage = $lop->status_progress_before_hold ?? $stage;
        }

        $states = self::stepperStates(
            Pt3InstallationPreparation::forLop($lop, $evidences),
            $stage,
            $lop->is_golive || $lop->status_progress === 'golive',
            $labelingIds,
        );
        $completed = count(array_filter(self::MITRA_STAGES, fn ($step) => $states[$step] === 'approved'));

        return [
            'states' => $states,
            'completed' => $completed,
            'percent' => intdiv(100 * $completed, count(self::MITRA_STAGES)),
            'complete' => $completed === count(self::MITRA_STAGES),
        ];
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
        return Pt3InstallationPreparation::evidenceGroup($file) ?? (string) $file->stage;
    }

    public function installation(BoqItem $boq, int $page, ?string $filter = null): array
    {
        $checklist = new Pt3InstallationEvidence(
            $boq,
            $this->evidences->where('boq_item_id', $boq->getKey())->where('evidence_type', 'progress_boq'),
            $this->mobile['installation_slots'][$boq->getKey()] ?? [],
        );

        return [
            'category' => $checklist->category,
            'perUnit' => $checklist->perUnit(),
            'volume' => $checklist->volume,
            'total' => $checklist->total,
            'received' => $checklist->received(),
            'approved' => $checklist->approved(),
            'units' => $checklist->units($page, (int) $boq->getKey(), $checklist->category === 'TIANG' ? $filter : null),
            'photoCounts' => $checklist->category === 'TIANG' ? $checklist->photoCounts() : collect(),
            'history' => $checklist->history(),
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
}
