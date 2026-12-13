<?php

namespace App\Http\Controllers;

use App\Models\Pt2Lop;
use App\Services\ProjectActivityService;
use App\Services\Pt2GoliveReadiness;
use App\Services\SdiGoliveCaptures;
use App\Services\TelegramWebhookEventService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SdiController extends Controller
{
    // Menampilkan Daftar LOP PT 2 untuk SDI Approval
    // Menampilkan Daftar LOP PT 2 untuk SDI Approval
    public function index(Request $request)
    {
        // Gunakan whereNotNull dan where('sdi_approval_status', '!=', '') 
        // untuk memastikan LOP yang belum dikirim admin (masih kosong/null) tersaring keluar sepenuhnya.
        $query = \App\Models\Pt2Lop::with(['project', 'assignment.teknisi'])
            ->whereNotNull('sdi_approval_status')
            ->where('sdi_approval_status', '!=', '')
            ->whereIn('sdi_approval_status', ['pending', 'approved']);

        // Logika Pencarian (Search)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('lop_name', 'like', '%' . $search . '%')
                ->orWhere('id_ihld', 'like', '%' . $search . '%')
                ->orWhere('sto', 'like', '%' . $search . '%')
                ->orWhereHas('project', function ($projQ) use ($search) {
                    $projQ->where('pid', 'like', '%' . $search . '%');
                });
            });
        }

        // Filter status jika ingin (opsional)
        if ($request->filled('status_filter')) {
            $query->where('sdi_approval_status', $request->status_filter);
        }

        // Revisi (permintaan user): kartu ringkasan (Total LOP / Waiting
        // Approval / Jumlah LOP Golive) utk menu Approval Golive PT 2 --
        // dihitung dari query dasar yg sama (sebelum search/status_filter/
        // pagination) supaya kartunya menggambarkan keseluruhan antrean PT 2,
        // bukan cuma hasil filter/halaman yg sedang dilihat.
        $summaryBase = \App\Models\Pt2Lop::whereNotNull('sdi_approval_status')
            ->where('sdi_approval_status', '!=', '')
            ->whereIn('sdi_approval_status', ['pending', 'approved']);

        $cards = [
            'total' => (clone $summaryBase)->count(),
            'waiting' => (clone $summaryBase)->where('sdi_approval_status', 'pending')->count(),
            'golive' => (clone $summaryBase)->where(function ($q) {
                $q->where('sdi_approval_status', 'approved')->orWhere('is_golive', 1);
            })->count(),
        ];

        $lops = $query->latest('updated_at')->paginate($request->per_page ?? 10)->withQueryString();

        return view('sdi.index', compact('lops', 'cards'));
    }

    public function submitGolive(Request $request, $lop_id, SdiGoliveCaptures $captures)
    {
        $lop = $captures->transaction(function () use ($request, $lop_id, $captures): Pt2Lop {
            $lop = Pt2Lop::lockForUpdate()->findOrFail($lop_id);
            if ($lop->is_golive || $lop->sdi_approval_status !== 'pending'
                || in_array($lop->status_progress, ['hold', 'drop', 'golive'], true)) {
                throw ValidationException::withMessages(['verification' => 'LOP harus berada dalam antrean verifikasi GoLive SDI.']);
            }

            $savedUim = $lop->golive_evidence_path;
            $files = $request->validate([
                'golive_evidence' => SdiGoliveCaptures::rules(! $savedUim),
                'capture_ihld' => SdiGoliveCaptures::rules(),
            ], [], ['golive_evidence' => 'Capture UIM', 'capture_ihld' => 'Capture IHLD']);
            Pt2GoliveReadiness::ensure($lop);
            $directory = 'evidences/golive/pt2/'.$lop->id_pt2_lop;

            $lop->update([
                'is_golive' => 1,
                'status_progress' => 'golive',
                'sdi_approval_status' => 'approved',
                'golive_evidence_path' => $savedUim ?: $captures->store($files['golive_evidence'], $directory),
                'capture_ihld_path' => $captures->store($files['capture_ihld'], $directory),
                'golive_at' => now(),
            ]);

            ProjectActivityService::log([
                'project_id' => $lop->pt2_project_id,
                'lop_id' => $lop->id_pt2_lop,
                'activity_type' => 'lop_golive_pt2',
                'title' => 'LOP PT 2 Go-Live (SDI)',
                'description' => 'Tim SDI memverifikasi Capture UIM dan IHLD untuk '.$lop->lop_name.'.',
                'status_after' => 'completed',
            ]);

            return $lop;
        });

        $lop->loadMissing(['project', 'assignment.teknisi']);
        $recipient = $lop->assignment?->teknisi;
        if ($recipient) {
            TelegramWebhookEventService::publishProjectGolive(
                $recipient,
                'PT2',
                (int) $lop->pt2_project_id,
                (int) $lop->id_pt2_lop,
                (string) ($lop->project?->project_name ?? 'Project PT2'),
                $lop->lop_name,
                ['is_pt2' => true],
            );
        }

        return back()->with('success', 'LOP berhasil GoLive. Capture UIM dan Capture IHLD telah tersimpan.');
    }
}
