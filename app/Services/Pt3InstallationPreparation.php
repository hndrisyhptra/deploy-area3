<?php

namespace App\Services;

use App\Models\Lop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class Pt3InstallationPreparation
{
    public const UPLOAD_REQUIRED = 'Lengkapi unggahan Material Delivery dan MoS sebelum melanjutkan ke Instalasi.';

    private const PREPARATION_STAGES = [
        ...Pt3PreparationWorkflow::WAITING_DELIVERY_STAGES,
        'material_delivery',
        'persiapan_instalasi',
    ];

    private const EVIDENCE_SLOTS = [
        'material_delivery' => ['delivery', ['material_delivery', 'persiapan', 'persiapan_instalasi']],
        'mos' => ['mos', ['persiapan', 'persiapan_instalasi']],
    ];

    public static function isPreparationStage(Lop $lop): bool
    {
        return in_array($lop->status_progress, self::PREPARATION_STAGES, true);
    }

    public static function evidenceGroup(object $evidence): ?string
    {
        [$group, $stages] = self::EVIDENCE_SLOTS[$evidence->evidence_type] ?? [null, []];

        return in_array($evidence->stage, $stages, true) ? $group : null;
    }

    public static function constrainReviewEvidence(Builder $query): void
    {
        $query->where(function (Builder $activeEvidence): void {
            foreach (self::EVIDENCE_SLOTS as $type => [, $stages]) {
                $activeEvidence->orWhere(fn (Builder $slot) => $slot
                    ->where('evidence_type', $type)->whereIn('stage', $stages));
            }
        });
    }

    public static function forLop(Lop $lop, Collection $evidences): Collection
    {
        return $evidences->filter(fn ($file) => $file->lop_id === null || (int) $file->lop_id === (int) $lop->getKey());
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

    public static function reviewState(Collection $delivery, Collection $mos): string
    {
        return self::evidenceState($delivery->concat($mos), $delivery->isNotEmpty() && $mos->isNotEmpty());
    }

    public static function isApproved(Lop $lop, Collection $evidences): bool
    {
        $groups = self::forLop($lop, $evidences)->groupBy(self::evidenceGroup(...));

        return self::reviewState($groups->get('delivery', collect()), $groups->get('mos', collect())) === 'approved';
    }

    public static function isSubmitted(Lop $lop, Collection $evidences): bool
    {
        $groups = self::forLop($lop, $evidences)->whereIn('status', ['pending', 'approved', 'rejected'])->groupBy(self::evidenceGroup(...));

        return $groups->has('delivery') && $groups->has('mos');
    }

    public static function canEditEvidence(Lop $lop): bool
    {
        return ! $lop->is_golive && (self::isPreparationStage($lop)
            || in_array($lop->status_progress, ['instalasi', 'pengukuran', 'finishing'], true));
    }

    public static function canUploadEvidence(Lop $lop, Collection $evidences, string $group): bool
    {
        if (! self::canEditEvidence($lop)) {
            return false;
        }

        $files = self::forLop($lop, $evidences)->filter(fn ($file) => self::evidenceGroup($file) === $group);

        return self::isPreparationStage($lop) || $files->isEmpty() || $files->contains('status', 'pending');
    }

    public static function advanceIfSubmitted(Lop $lop, Collection $evidences, int $actorId): bool
    {
        if ($lop->is_golive || ! self::isPreparationStage($lop) || ! self::isSubmitted($lop, $evidences)) {
            return false;
        }

        $previousStage = $lop->status_progress;
        $lop->advanceStage('instalasi', $actorId);
        ProjectActivityService::log([
            'project_id' => $lop->project_id,
            'lop_id' => $lop->getKey(),
            'user_id' => $actorId,
            'activity_type' => 'stage_transition',
            'title' => 'Eviden Persiapan Instalasi Lengkap',
            'description' => 'Material Delivery dan MoS telah diunggah. LOP dapat melanjutkan Instalasi.',
            'stage' => 'persiapan_instalasi',
            'status_before' => $previousStage,
            'status_after' => 'instalasi',
        ]);

        return true;
    }
}
