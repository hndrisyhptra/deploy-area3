<?php

namespace App\Services;

use App\Models\LopMeasurementCheck;
use App\Models\Project;
use Illuminate\Support\Collection;

final class Pt3MitraEvidenceFlow
{
    private const NEXT_STAGE = [
        'persiapan_instalasi' => 'instalasi',
        'instalasi' => 'pengukuran',
        'pengukuran' => 'finishing',
    ];

    private const UPLOAD_REQUIRED = [
        'persiapan_instalasi' => Pt3InstallationPreparation::UPLOAD_REQUIRED,
        'instalasi' => 'Lengkapi semua slot foto Instalasi pada item BOQ sebelum melanjutkan ke Pengukuran.',
        'pengukuran' => 'Lengkapi eviden Pengukuran atau tandai item yang tidak berlaku sebelum melanjutkan ke Finishing.',
    ];

    private array $submitted = [];

    private ?array $materialSource = null;

    private ?Collection $measurementChecks = null;

    private ?Collection $installationChecklists = null;

    public function __construct(private readonly Project $project) {}

    public function materialSource(): array
    {
        return $this->materialSource ??= $this->project->materialProgressItems();
    }

    public function measurementChecks(): Collection
    {
        return $this->measurementChecks ??= $this->project->lop->measurementChecks()->get()->keyBy('item_key');
    }

    public function approvedForFinalization(): bool
    {
        if (! Pt3InstallationPreparation::isApproved($this->project->lop, $this->project->evidences)) {
            return false;
        }

        if (! $this->installationChecklists()->every(fn (Pt3InstallationEvidence $item) => $item->approvedForClose())) {
            return false;
        }

        $checks = $this->measurementChecks();
        $groups = $this->measurementGroups($this->lopEvidences()->where('stage', 'pengukuran'));

        return collect(LopMeasurementCheck::ITEMS)->every(function ($item) use ($checks, $groups): bool {
            $files = $groups->get($item, collect());

            return $checks->get($item)?->is_not_applicable
                || ($files->isNotEmpty() && $files->every(fn ($file) => $file->status === 'approved'));
        });
    }

    public function labeling(): Pt3FinishingLabeling
    {
        return new Pt3FinishingLabeling($this->project->getRelation('pt3Preparation')?->labeling_item_ids, $this->lopEvidences());
    }

    public function labelingApproved(): bool
    {
        $labeling = $this->labeling();

        return $labeling->state() === 'approved' && $labeling->selectionMatches($this->materialSource()['items']);
    }

    public function submitted(string $stage): bool
    {
        return $this->submitted[$stage] ??= match ($stage) {
            'persiapan_instalasi' => Pt3InstallationPreparation::isSubmitted($this->project->lop, $this->project->evidences),
            'instalasi' => $this->installationSubmitted(),
            'pengukuran' => $this->measurementSubmitted(),
            default => false,
        };
    }

    public function accessError(string $stage): ?string
    {
        if (! in_array($stage, self::NEXT_STAGE, true)) {
            return null;
        }

        foreach (self::NEXT_STAGE as $previous => $next) {
            if (! $this->submitted($previous)) {
                return self::UPLOAD_REQUIRED[$previous];
            }
            if ($next === $stage) {
                break;
            }
        }

        return null;
    }

    public function readyForReview(string $stage): bool
    {
        return match ($stage) {
            'instalasi' => $this->installationSubmitted(forReview: true),
            'pengukuran' => $this->measurementSubmitted(forReview: true),
            default => false,
        };
    }

    public function advance(int $actorId): void
    {
        $lop = $this->project->lop;
        if ($lop->is_golive) {
            return;
        }

        Pt3InstallationPreparation::advanceIfSubmitted($lop, $this->project->evidences, $actorId);

        foreach (['instalasi' => 'pengukuran', 'pengukuran' => 'finishing'] as $current => $next) {
            if ($lop->status_progress !== $current || $this->accessError($next)) {
                continue;
            }

            $lop->advanceStage($next, $actorId);
            ProjectActivityService::log([
                'project_id' => $lop->project_id,
                'lop_id' => $lop->getKey(),
                'user_id' => $actorId,
                'activity_type' => 'stage_transition',
                'title' => 'Eviden '.ucfirst($current).' Lengkap',
                'description' => 'Unggahan wajib sudah lengkap. LOP dapat melanjutkan '.ucfirst($next).'.',
                'stage' => $current,
                'status_before' => $current,
                'status_after' => $next,
            ]);
        }
    }

    private function installationSubmitted(bool $forReview = false): bool
    {
        $items = $this->installationChecklists();

        return $items->isNotEmpty() && $items->every(fn (Pt3InstallationEvidence $item) => $item->submitted($forReview));
    }

    public function installationChecklists(): Collection
    {
        if ($this->installationChecklists !== null) {
            return $this->installationChecklists;
        }

        $photosByItem = $this->lopEvidences()->where('stage', 'instalasi')->where('evidence_type', 'progress_boq')->groupBy('boq_item_id');

        return $this->installationChecklists = $this->materialSource()['items']->keyBy('id_boq')
            ->map(fn ($item, $id) => new Pt3InstallationEvidence($item, $photosByItem->get($id, collect())));
    }

    private function measurementSubmitted(bool $forReview = false): bool
    {
        $checks = $this->measurementChecks();
        $files = $this->uploadedEvidences('pengukuran');
        $submitted = $this->measurementGroups($forReview ? $files->where('status', '!=', 'rejected') : $files);

        return collect(LopMeasurementCheck::ITEMS)->every(fn ($item) => $submitted->has($item) || $checks->get($item)?->is_not_applicable);
    }

    private function measurementGroups(Collection $evidences): Collection
    {
        return $evidences->groupBy(fn ($evidence) => LopMeasurementCheck::itemKeyForEvidenceType($evidence->evidence_type));
    }

    public function uploadedEvidences(string $stage): Collection
    {
        return $this->lopEvidences()->where('stage', $stage)->whereIn('status', ['pending', 'approved', 'rejected']);
    }

    private function lopEvidences(): Collection
    {
        return Pt3InstallationPreparation::forLop($this->project->lop, $this->project->evidences);
    }
}
