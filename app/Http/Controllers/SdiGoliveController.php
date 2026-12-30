<?php

namespace App\Http\Controllers;

use App\Models\Lop;
use App\Models\ProjectAssignment;
use App\Services\ProjectActivityService;
use App\Services\SdiGoliveCaptures;
use App\Services\TelegramWebhookEventService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Section AF: verifikasi tahap Golive (sequence 11) utk LOP REGULER (model
 * Lop) -- TERPISAH dari SdiController (yang cuma menangani LOP PT2/Pt2Lop
 * lewat submitGolive()). LOP yang muncul di sini adalah yang sudah sampai
 * status_progress 'fi_ogp_golive' (sequence 10) dan dokumen submission-nya
 * (LopGoliveSubmission, diisi Admin di ProjectController::reviewGolive()/
 * submitGoliveDocuments()) sudah lengkap. SDI upload Capture UIM dan IHLD,
 * lalu LOP resmi jadi 'golive' + lops.is_golive=true.
 */
class SdiGoliveController extends Controller
{
    public function index(Request $request)
    {
        // Revisi (permintaan user): tampilan Approval Golive PT 3
        // disamakan dgn PT 2 -- filter tab Semua/Waiting Approval/Sudah
        // Go-Live. Query dasar sekarang mencakup fi_ogp_golive DAN golive
        // (non-PT2) supaya "Semua" & "Sudah Go-Live" tidak kosong (dulu
        // cuma nampilin fi_ogp_golive, LOP yg sudah golive otomatis
        // hilang dari tabel ini).
        $query = Lop::with(['project', 'goliveSubmission', 'goliveVerification'])
            ->whereIn('status_progress', ['fi_ogp_golive', 'golive'])
            ->whereHas('goliveSubmission', fn ($submission) => $submission->where('submission_status', 'submitted'))
            ->whereRaw("UPPER(COALESCE(program_sap, '')) NOT LIKE '%PT2%'")
            ->whereRaw("UPPER(COALESCE(program_sap, '')) NOT LIKE '%PT-2%'")
            ->whereRaw("UPPER(COALESCE(program_sap, '')) NOT LIKE '%PT 2%'");

        if ($request->filled('status_filter')) {
            if ($request->status_filter === 'pending') {
                $query->where('status_progress', 'fi_ogp_golive');
            } elseif ($request->status_filter === 'approved') {
                $query->where(function ($q) {
                    $q->where('status_progress', 'golive')->orWhere('is_golive', 1);
                });
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('lop_name', 'like', '%'.$search.'%')
                    ->orWhere('id_ihld', 'like', '%'.$search.'%')
                    ->orWhere('sto', 'like', '%'.$search.'%');
            });
        }

        // Revisi (permintaan user): kartu ringkasan (Total LOP / Waiting
        // Approval / Jumlah LOP Golive) utk menu Approval Golive PT
        // 3/Reguler. Cakupannya SENGAJA lebih luas dari $query di atas
        // ($query cuma nampilin yg masih fi_ogp_golive -- LOP yg sudah
        // golive otomatis hilang dari tabel) -- kartu di sini menghitung
        // SEMUA LOP yg pernah masuk antrean Golive (fi_ogp_golive ATAU
        // golive), non-PT2 (dari program_sap, konsisten dgn helper isPt2 di
        // ProjectController/SdiGoliveController::verify()), supaya "Total
        // LOP" tidak menyusut begitu LOP-nya sudah di-golive-kan.
        $summaryBase = Lop::whereIn('status_progress', ['fi_ogp_golive', 'golive'])
            ->whereHas('goliveSubmission', fn ($submission) => $submission->where('submission_status', 'submitted'))
            ->whereRaw("UPPER(COALESCE(program_sap, '')) NOT LIKE '%PT2%'")
            ->whereRaw("UPPER(COALESCE(program_sap, '')) NOT LIKE '%PT-2%'")
            ->whereRaw("UPPER(COALESCE(program_sap, '')) NOT LIKE '%PT 2%'");

        $cards = [
            'total' => (clone $summaryBase)->count(),
            'waiting' => (clone $summaryBase)->where('status_progress', 'fi_ogp_golive')->count(),
            'golive' => (clone $summaryBase)->where(function ($q) {
                $q->where('status_progress', 'golive')->orWhere('is_golive', 1);
            })->count(),
        ];

        $lops = $query->latest('updated_at')->paginate($request->per_page ?? 10)->withQueryString();

        return view('sdi.golive.index', compact('lops', 'cards'));
    }

    public function show($id)
    {
        $lop = Lop::with(['project', 'goliveSubmission', 'goliveVerification'])->findOrFail($id);

        return view('sdi.golive.show', compact('lop'));
    }

    public function downloadDocument(int $id, string $key, int $index, AdminMitraGoliveController $documents)
    {
        $lop = Lop::with('goliveSubmission')->findOrFail($id);
        abort_unless($lop->goliveSubmission?->isSubmitted(), 404);

        return $documents->downloadDocument($lop, $key, $index);
    }

    public function verify(Request $request, $id, SdiGoliveCaptures $captures)
    {
        $lop = $captures->transaction(function () use ($request, $id, $captures): Lop {
            $lop = Lop::with(['goliveSubmission', 'goliveVerification'])->lockForUpdate()->findOrFail($id);

            if ($lop->is_golive || $lop->status_progress !== 'fi_ogp_golive'
                || preg_match('/PT[\s-]*2/i', (string) $lop->program_sap)) {
                throw ValidationException::withMessages(['verification' => 'LOP harus berada dalam antrean verifikasi GoLive PT3.']);
            }

            if (! $lop->goliveSubmission?->isSubmitted() || ! $lop->goliveSubmission->isComplete()) {
                throw ValidationException::withMessages(['verification' => 'Empat kategori dokumen FI-OGP harus lengkap dan sudah disubmit.']);
            }

            $savedUim = $lop->goliveVerification?->capture_uim_path;
            $files = $request->validate([
                'capture_uim' => SdiGoliveCaptures::rules(! $savedUim),
                'capture_ihld' => SdiGoliveCaptures::rules(),
            ], [], ['capture_uim' => 'Capture UIM', 'capture_ihld' => 'Capture IHLD']);
            $directory = 'evidences/golive/'.$lop->id_lop;

            $lop->goliveVerification()->updateOrCreate([], [
                'capture_uim_path' => $savedUim ?: $captures->store($files['capture_uim'], $directory),
                'capture_ihld_path' => $captures->store($files['capture_ihld'], $directory),
                'verified_by' => auth()->id(),
                'verified_at' => now(),
            ]);

            ProjectActivityService::log([
                'project_id' => $lop->project_id,
                'lop_id' => $lop->id_lop,
                'activity_type' => 'golive_verification_upload',
                'title' => 'Capture UIM dan IHLD Diverifikasi SDI',
                'description' => 'Tim SDI memverifikasi Capture UIM dan IHLD untuk '.$lop->lop_name.'.',
                'stage' => 'golive',
            ]);

            $lop->advanceStage('golive', auth()->id());
            $lop->update([
                'is_golive' => true,
                'golive_at' => now(),
            ]);

            ProjectActivityService::log([
                'project_id' => $lop->project_id,
                'lop_id' => $lop->id_lop,
                'activity_type' => 'lop_golive',
                'title' => 'LOP Golive',
                'description' => 'LOP resmi Golive setelah verifikasi Capture UIM dan IHLD oleh SDI.',
                'stage' => 'golive',
                'status_before' => 'fi_ogp_golive',
                'status_after' => 'golive',
            ]);

            return $lop;
        });

        $assignment = ProjectAssignment::with(['waspang', 'teknisi'])
            ->where('project_id', $lop->project_id)
            ->first();
        $recipients = collect([$assignment?->waspang, $assignment?->teknisi])->filter()->unique('id_user');
        $lop->loadMissing('project');

        foreach ($recipients as $recipient) {
            TelegramWebhookEventService::publishProjectGolive(
                $recipient,
                'PT3',
                (int) $lop->project_id,
                (int) $lop->id_lop,
                (string) ($lop->project?->project_name ?? 'Project PT3'),
                $lop->lop_name,
                ['pid' => $lop->project?->pid],
            );
        }

        return redirect()->route('sdi.golive.index')->with('success', 'LOP berhasil diverifikasi dan di-Golive-kan.');
    }
}
