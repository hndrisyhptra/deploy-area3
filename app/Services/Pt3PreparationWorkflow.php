<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\Notification;
use App\Models\ProjectAssignment;
use App\Models\Pt3Preparation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class Pt3PreparationWorkflow
{
    public const VERIFICATION_STAGE = 'go_deploy';

    public const WAITING_DELIVERY_STAGES = [self::VERIFICATION_STAGE, 'drm'];

    public function queueReadyLops(array $lopIds, ?int $actorId): int
    {
        if ($lopIds === [] || ! app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations')) {
            return 0;
        }

        $queued = 0;
        sort($lopIds);
        foreach (array_chunk($lopIds, 200) as $batch) {
            $queued += DB::transaction(function () use ($batch, $actorId): int {
                $preparations = Pt3Preparation::whereIn('lop_id', $batch)->where('review_status', 'draft')
                    ->orderBy('lop_id')->lockForUpdate()->get()->keyBy('lop_id');
                if ($preparations->isEmpty()) {
                    return 0;
                }
                $lops = Lop::whereKey($preparations->keys()->all())
                    ->where('status_progress', 'inisiasi')->where('is_golive', false)->boqPlanReady()
                    ->orderBy('id_lop')->lockForUpdate()->get();
                foreach ($lops as $lop) {
                    $this->queueReview($preparations[$lop->getKey()], $lop, $actorId);
                }

                return $lops->count();
            }, 3);
        }

        return $queued;
    }

    public function upload(Pt3Preparation $preparation, User $actor, string $category, UploadedFile $file): void
    {
        $path = $file->store("pt3-preparation/{$preparation->lop_id}", 'local');
        if (! $path) {
            throw ValidationException::withMessages(['file' => 'Berkas gagal disimpan.']);
        }

        try {
            DB::transaction(function () use ($preparation, $actor, $category, $file, $path): void {
                $preparation = $this->lock($preparation);
                $this->requireStatus($preparation, ['draft', 'pending', 'returned']);
                $lop = $this->lockLop($preparation);
                $this->requireLopStatus($lop, ['inisiasi', 'drm', self::VERIFICATION_STAGE]);
                $this->requireBoq($lop);
                $document = $preparation->documents()->create([
                    'category' => $category,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'uploaded_by' => $actor->getKey(),
                ]);
                if ($lop->status_progress === self::VERIFICATION_STAGE && $preparation->go_deploy_started_at === null) {
                    $preparation->update(['go_deploy_started_at' => $document->created_at]);
                }
                $this->log($preparation, $actor, 'pt3_drm_document_uploaded', 'Berkas DRM Diunggah', Pt3Preparation::DOCUMENTS[$category], ['document_id' => $document->getKey()]);
            }, 3);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }
    }

    public function submit(Pt3Preparation $preparation, User $actor): void
    {
        DB::transaction(function () use ($preparation, $actor): void {
            $preparation = $this->lock($preparation);
            $this->requireStatus($preparation, ['draft', 'returned']);
            $lop = $this->lockLop($preparation);
            $this->requireLopStatus($lop, ['inisiasi', 'drm', self::VERIFICATION_STAGE]);

            $this->requireBoq($lop);
            $this->queueReview($preparation, $lop, $actor->getKey());
        }, 3);
    }

    public function review(Pt3Preparation $preparation, User $actor, bool $approved, ?string $note): void
    {
        DB::transaction(function () use ($preparation, $actor, $approved, $note): void {
            $preparation = $this->lock($preparation, $actor);
            $this->requireStatus($preparation, ['pending']);
            $lop = $this->lockLop($preparation);
            $this->requireLopStatus($lop, ['drm', self::VERIFICATION_STAGE]);
            if ($approved) {
                $this->requireBoq($lop);
            }

            $preparation->update([
                'review_status' => $approved ? 'verified' : 'returned',
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => now(),
                'reviewed_document_id' => $preparation->documents()->max('id'),
                'review_note' => $note,
            ]);

            $this->log($preparation, $actor, $approved ? 'pt3_go_deploy_verified' : 'pt3_go_deploy_returned',
                $approved ? 'Go Deploy Disetujui' : 'Go Deploy Dikembalikan', $note);

            if ($approved && $preparation->mitra_id) {
                $this->openFieldWork($preparation, $lop, $preparation->mitra()->firstOrFail());
            }
        }, 3);
    }

    public function assign(Pt3Preparation $preparation, User $actor, int $mitraId): void
    {
        DB::transaction(function () use ($preparation, $actor, $mitraId): void {
            $preparation = $this->lock($preparation, $actor);
            $lop = $this->lockLop($preparation);
            $preparation->setRelation('lop', $lop);
            if (! $preparation->canAssignMitra()) {
                throw ValidationException::withMessages(['preparation' => 'LOP ini sudah memiliki penugasan Mitra atau statusnya sudah berubah.']);
            }
            if (in_array($lop->status_progress, self::WAITING_DELIVERY_STAGES, true)) {
                $this->requireBoq($lop);
            }

            $mitra = MitraAssignments::lockActiveMitra($mitraId);
            MitraAssignments::assertMitraLocation($mitra, $lop);

            if ($preparation->review_status === 'pending') {
                $preparation->fill([
                    'review_status' => 'verified',
                    'reviewed_by' => $actor->getKey(),
                    'reviewed_at' => now(),
                    'reviewed_document_id' => $preparation->documents()->max('id'),
                    'review_note' => null,
                ]);
                $this->log($preparation, $actor, 'pt3_go_deploy_verified', 'Go Deploy Disetujui saat Penugasan');
            }
            $preparation->update([
                'assigned_by' => $actor->getKey(),
                'mitra_id' => $mitraId,
                'assigned_at' => now(),
            ]);
            $this->log($preparation, $actor, 'pt3_mitra_assigned', 'Mitra Ditugaskan', null, ['mitra_id' => $mitraId]);

            $this->openFieldWork($preparation, $lop, $mitra);
        }, 3);
    }

    public function reassign(Pt3Preparation $preparation, User $actor, int $currentMitraId, int $newMitraId): void
    {
        DB::transaction(function () use ($preparation, $actor, $currentMitraId, $newMitraId): void {
            [$preparation, $lop] = $this->lockExistingAssignment($preparation, $actor, $currentMitraId);
            $mitra = MitraAssignments::lockActiveMitra($newMitraId, $currentMitraId);
            MitraAssignments::assertMitraLocation($mitra, $lop);
            $preparation->update([
                'assigned_by' => $actor->getKey(),
                'mitra_id' => $mitra->getKey(),
                'assigned_at' => now(),
            ]);
            $this->openFieldWork($preparation, $lop, $mitra, $currentMitraId);
            $this->log($preparation, $actor, 'pt3_mitra_reassigned', 'Mitra Diganti', "Penugasan diteruskan ke {$mitra->name}.",
                ['previous_mitra_id' => $currentMitraId, 'mitra_id' => $mitra->getKey()]);
        }, 3);
    }

    public function resetAssignment(Pt3Preparation $preparation, User $actor, int $currentMitraId): void
    {
        DB::transaction(function () use ($preparation, $actor, $currentMitraId): void {
            [$preparation] = $this->lockExistingAssignment($preparation, $actor, $currentMitraId);

            $assignments = ProjectAssignment::where('project_id', $preparation->project_id)
                ->where('waspang_id', $currentMitraId);
            (clone $assignments)->whereNotNull('teknisi_id')->update(['waspang_id' => null]);
            $assignments->whereNull('teknisi_id')->delete();

            $preparation->update([
                'review_status' => 'verified',
                'assigned_by' => null,
                'mitra_id' => null,
                'assigned_at' => null,
            ]);
            $this->log($preparation, $actor, 'pt3_mitra_assignment_reset', 'Penugasan Mitra Dilepas', null,
                ['previous_mitra_id' => $currentMitraId]);
        }, 3);
    }

    private function lockExistingAssignment(Pt3Preparation $preparation, User $actor, int $currentMitraId): array
    {
        $preparation = $this->lock($preparation, $actor);
        $lop = $this->lockLop($preparation);
        $preparation->setRelation('lop', $lop);
        $this->assertSingleLopProject($preparation);
        if (! $preparation->canChangeMitra()) {
            throw ValidationException::withMessages(['mitra_id' => 'Penugasan LOP ini sudah tidak dapat diubah.']);
        }
        MitraAssignments::assertCurrentMitra((int) $preparation->mitra_id, $currentMitraId);

        return [$preparation, $lop];
    }

    private function openFieldWork(Pt3Preparation $preparation, Lop $lop, User $mitra, ?int $previousMitraId = null): void
    {
        $assignmentData = ['waspang_id' => $mitra->getKey(), 'assigned_by' => $preparation->assigned_by];
        $isReassign = $previousMitraId !== null;
        $assignments = ProjectAssignment::where('project_id', $preparation->project_id);
        if ($isReassign) {
            if (! $assignments->where('waspang_id', $previousMitraId)->update($assignmentData)) {
                throw ValidationException::withMessages(['mitra_id' => 'Catatan penugasan tidak ditemukan. Reset Assign lalu pilih Mitra kembali.']);
            }
        } else {
            $this->assertSingleLopProject($preparation);
            $assignments->updateOrCreate(['project_id' => $preparation->project_id], $assignmentData);
        }
        $preparation->update(['review_status' => 'assigned']);
        if (! $isReassign && $lop->status_progress === 'drm') {
            $lop->advanceStage(self::VERIFICATION_STAGE, $preparation->assigned_by);
        }

        $title = $isReassign ? 'LOP Ditugaskan Ulang' : 'LOP Baru Ditugaskan';
        Notification::create([
            'user_id' => $mitra->getKey(),
            'project_id' => $preparation->project_id,
            'type' => 'new_order',
            'title' => $title,
            'message' => "Anda ditugaskan untuk {$lop->lop_name}.",
            'redirect_url' => route('waspang.projects.show', $preparation->project_id),
        ]);

        TelegramWebhookEventService::publishToUser($mitra, 'project_assigned', $title,
            "Anda ditugaskan untuk {$lop->lop_name}.", [
                'project_name' => $lop->lop_name,
                'id_ihld' => $lop->id_ihld,
                'role_assigned_as' => 'waspang',
                'is_reassign' => $isReassign,
            ], ['project_id' => $preparation->project_id, 'lop_id' => $lop->getKey()]);
    }

    public function assertSingleLopProject(Pt3Preparation $preparation): void
    {
        $siblings = Lop::where('project_id', $preparation->project_id)
            ->whereKeyNot($preparation->lop_id)
            ->exists();
        abort_if($siblings, 409, 'Project ini memiliki beberapa LOP. Assignment Preparation harus dipisahkan sebelum melanjutkan.');
    }

    private function lock(Pt3Preparation $preparation, ?User $reviewer = null): Pt3Preparation
    {
        return Pt3Preparation::whereKey($preparation->getKey())
            ->when($reviewer, fn ($query) => $query->forDistrict($reviewer))
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockLop(Pt3Preparation $preparation): Lop
    {
        return Lop::where('project_id', $preparation->project_id)
            ->lockForUpdate()->findOrFail($preparation->lop_id);
    }

    private function requireStatus(Pt3Preparation $preparation, array $statuses): void
    {
        if (! in_array($preparation->review_status, $statuses, true)) {
            throw ValidationException::withMessages(['preparation' => 'Aksi tidak tersedia untuk posisi pengajuan ini. Muat ulang halaman untuk melihat status terbaru.']);
        }
    }

    private function requireLopStatus(Lop $lop, array $statuses): void
    {
        if ($lop->is_golive || ! in_array($lop->status_progress, $statuses, true)) {
            throw ValidationException::withMessages(['preparation' => 'Status LOP sudah berubah dan aksi Preparation tidak dapat dilakukan.']);
        }
    }

    private function requireBoq(Lop $lop): void
    {
        if (! Lop::whereKey($lop->getKey())->boqPlanReady()->exists()) {
            throw ValidationException::withMessages(['preparation' => 'Hubungkan BOQ Plan dengan volume positif dan package ke ID IHLD ini.']);
        }
    }

    private function queueReview(Pt3Preparation $preparation, Lop $lop, ?int $actorId): void
    {
        $preparation->update([
            'review_status' => 'pending',
            'submitted_at' => now(),
            'review_note' => null,
        ]);
        $lop->advanceStage(self::VERIFICATION_STAGE, $actorId);
        ProjectActivityService::log([
            'project_id' => $lop->project_id,
            'lop_id' => $lop->getKey(),
            'user_id' => $actorId,
            'activity_type' => 'pt3_go_deploy_requested',
            'title' => 'Siap Verifikasi Go Deploy',
            'stage' => self::VERIFICATION_STAGE,
            'status_after' => self::VERIFICATION_STAGE,
        ]);
    }

    private function log(Pt3Preparation $preparation, User $actor, string $type, string $title, ?string $description = null, array $meta = []): void
    {
        ProjectActivityService::log([
            'project_id' => $preparation->project_id,
            'lop_id' => $preparation->lop_id,
            'user_id' => $actor->getKey(),
            'activity_type' => $type,
            'stage' => self::VERIFICATION_STAGE,
            'title' => $title,
            'description' => $description,
            'status_after' => $preparation->review_status,
            'meta' => $meta,
        ]);
    }
}
