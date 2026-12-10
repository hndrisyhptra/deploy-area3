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
    public function upload(Pt3Preparation $preparation, User $actor, string $category, UploadedFile $file): void
    {
        $path = $file->store("pt3-preparation/{$preparation->lop_id}", 'local');
        if (! $path) {
            throw ValidationException::withMessages(['file' => 'Berkas gagal disimpan.']);
        }

        try {
            DB::transaction(function () use ($preparation, $actor, $category, $file, $path): void {
                $preparation = $this->lock($preparation);
                $this->requireStatus($preparation, ['draft', 'returned']);
                $lop = $this->lockLop($preparation);
                $this->requireLopStatus($lop, ['inisiasi', 'drm']);
                $this->requireBoq($lop);
                $document = $preparation->documents()->create([
                    'category' => $category,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'uploaded_by' => $actor->getKey(),
                ]);
                $this->log($preparation, $actor, 'pt3_drm_document_uploaded', 'Berkas DRM Diunggah', Pt3Preparation::DOCUMENTS[$category], ['document_id' => $document->getKey()]);
                if ($preparation->review_status === 'draft' && $this->documentsReady($preparation)) {
                    $this->queueReview($preparation, $lop, $actor);
                }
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
            $this->requireLopStatus($lop, ['inisiasi', 'drm']);

            $this->requireBoq($lop);
            if (! $this->documentsReady($preparation)) {
                throw ValidationException::withMessages(['preparation' => 'Lengkapi NDE Penunjukan Mitra, Dokumen Survey, dan Dokumen Perizinan.']);
            }
            if ($preparation->review_status === 'returned'
                && ! $preparation->documents()->where('id', '>', $preparation->reviewed_document_id)->exists()) {
                throw ValidationException::withMessages(['preparation' => 'Unggah berkas yang sudah diperbaiki sebelum mengajukan ulang.']);
            }
            $this->queueReview($preparation, $lop, $actor);
        }, 3);
    }

    public function review(Pt3Preparation $preparation, User $actor, bool $approved, ?string $note): void
    {
        DB::transaction(function () use ($preparation, $actor, $approved, $note): void {
            $preparation = $this->lock($preparation, $actor);
            $this->requireStatus($preparation, ['pending']);
            $lop = $this->lockLop($preparation);
            $this->requireLopStatus($lop, ['drm']);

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
                $this->openFieldWork($preparation, $lop, $preparation->mitra()->firstOrFail(), $actor);
            }
        }, 3);
    }

    public function assign(Pt3Preparation $preparation, User $actor, int $mitraId): void
    {
        DB::transaction(function () use ($preparation, $actor, $mitraId): void {
            $preparation = $this->lock($preparation, $actor);
            if (! $preparation->canAssignMitra()) {
                throw ValidationException::withMessages(['preparation' => 'LOP ini sudah memiliki penugasan Mitra atau statusnya sudah berubah.']);
            }
            $lop = $this->lockLop($preparation);
            $this->requireLopStatus($lop, ['inisiasi', 'drm']);

            $mitra = User::whereKey($mitraId)->roleCode('waspang')->where('status', 'active')->lockForUpdate()->first();
            if (! $mitra) {
                throw ValidationException::withMessages(['mitra_id' => 'Pilih akun Mitra yang aktif.']);
            }

            $this->assertSingleLopProject($preparation);

            $preparation->update([
                'assigned_by' => $actor->getKey(),
                'mitra_id' => $mitraId,
                'assigned_at' => now(),
            ]);
            $this->log($preparation, $actor, 'pt3_mitra_assigned', 'Mitra Ditugaskan', null, ['mitra_id' => $mitraId]);

            if ($preparation->review_status === 'verified') {
                $this->openFieldWork($preparation, $lop, $mitra, $actor);
            }
        }, 3);
    }

    private function openFieldWork(Pt3Preparation $preparation, Lop $lop, User $mitra, User $actor): void
    {
        $this->assertSingleLopProject($preparation);
        ProjectAssignment::updateOrCreate(
            ['project_id' => $preparation->project_id],
            ['waspang_id' => $mitra->getKey(), 'assigned_by' => $preparation->assigned_by],
        );
        $preparation->update(['review_status' => 'assigned']);
        $lop->advanceStage('material_delivery', $actor->getKey());

        Notification::create([
            'user_id' => $mitra->getKey(),
            'project_id' => $preparation->project_id,
            'type' => 'new_order',
            'title' => 'LOP Baru Ditugaskan',
            'message' => "Anda ditugaskan untuk {$lop->lop_name}.",
            'redirect_url' => route('waspang.projects.show', $preparation->project_id),
        ]);

        TelegramWebhookEventService::publishToUser($mitra, 'project_assigned', 'LOP Baru Ditugaskan',
            "Anda ditugaskan untuk {$lop->lop_name}.", [
                'project_name' => $lop->lop_name,
                'id_ihld' => $lop->id_ihld,
                'role_assigned_as' => 'waspang',
                'is_reassign' => false,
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
        if (! $lop->package_id || ! $lop->boqItems()->whereNotNull('quantity_plan')->exists()) {
            throw ValidationException::withMessages(['preparation' => 'Hubungkan BOQ Plan dan package ke ID IHLD ini sebelum mengajukan DRM.']);
        }
    }

    private function documentsReady(Pt3Preparation $preparation): bool
    {
        return $preparation->documents()->whereIn('category', array_keys(Pt3Preparation::DOCUMENTS))
            ->distinct()->count('category') === count(Pt3Preparation::DOCUMENTS);
    }

    private function queueReview(Pt3Preparation $preparation, Lop $lop, User $actor): void
    {
        $preparation->update([
            'review_status' => 'pending',
            'drm_at' => $preparation->drm_at ?? now(),
            'submitted_at' => now(),
            'review_note' => null,
        ]);
        $lop->advanceStage('drm', $actor->getKey());
        $this->log($preparation, $actor, 'pt3_go_deploy_requested', 'Go Deploy Diajukan');
    }

    private function log(Pt3Preparation $preparation, User $actor, string $type, string $title, ?string $description = null, array $meta = []): void
    {
        ProjectActivityService::log([
            'project_id' => $preparation->project_id,
            'lop_id' => $preparation->lop_id,
            'user_id' => $actor->getKey(),
            'activity_type' => $type,
            'stage' => $type === 'pt3_mitra_assigned' ? 'material_delivery' : 'drm',
            'title' => $title,
            'description' => $description,
            'status_after' => $preparation->review_status,
            'meta' => $meta,
        ]);
    }
}
