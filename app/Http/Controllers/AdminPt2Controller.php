<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Pt2Project;
use App\Models\Pt2Lop;
use App\Models\SurveyPt2;
use App\Models\Pt2Evidence;
use App\Models\DismantlePt2;
use App\Models\MancorePt2;
use App\Models\User;
use App\Services\ProjectActivityService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

class AdminPt2Controller extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | FUNGSI INDEX (HALAMAN DAFTAR PROJECT & LOP ACCORDION)
    |--------------------------------------------------------------------------
    */
    public function index(Request $request, ?bool $untsel = null)
    {
        $query = Pt2Project::with([
            'lops.evidences:pt2_lop_id,stage',
            'lops.surveys:pt2_lop_id',
            'lops.mancores:pt2_lop_id',
            'lops.dismantles:pt2_lop_id',
        ]);
        if ($untsel !== null) {
            $query->forUntsel($untsel);
        }

        if ($request->filled('project_id')) {
            $query->where('id_pt2_project', (int) $request->project_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                  ->orWhere('pid', 'like', "%{$search}%")
                  ->orWhere('pid_sap', 'like', "%{$search}%")
                  ->orWhereHas('lops', function ($lop) use ($search) {
                      $lop->where('sto', 'like', "%{$search}%")
                          ->orWhere('branch', 'like', "%{$search}%")
                          ->orWhere('mitra_name', 'like', "%{$search}%")
                          ->orWhere('lop_name', 'like', "%{$search}%")
                          ->orWhere('id_ihld', 'like', "%{$search}%");
                  });
            });
        }

        $regions = [
            'JATIM' => ['SIDOARJO', 'SURABAYA', 'MADIUN', 'JEMBER', 'LAMONGAN', 'MALANG'],
            'JATENG DIY' => ['YOGYAKARTA', 'SEMARANG', 'PURWOKERTO', 'PEKALONGAN', 'SURAKARTA', 'MAGELANG'],
            'BALNUS' => ['DENPASAR', 'KUPANG', 'MATARAM', 'FLORES']
        ];

        if ($request->filled('region')) {
            $selectedRegion = strtoupper($request->region);
            if (isset($regions[$selectedRegion])) {
                $query->whereHas('lops', fn ($lop) => $lop->whereIn(DB::raw('UPPER(branch)'), $regions[$selectedRegion]));
            }
        }

        if ($request->filled('branch')) {
            $query->whereHas('lops', fn ($lop) => $lop->whereRaw('UPPER(branch) = ?', [strtoupper($request->branch)]));
        }

        if ($request->filled('status_progress')) {
            $query->whereHas('lops', fn ($lop) => $lop->where('status_progress', $request->status_progress));
        }

        $perPage = (int) $request->input('per_page', 10);
        $perPage = in_array($perPage, [10, 20, 50, 100], true) ? $perPage : 10;
        $projects = $query->latest('updated_at')->paginate($perPage)->onEachSide(1)->withQueryString();
        $showAllLops = $request->boolean('show_all_lops') && $request->filled('project_id');
        $visibleLopsByProject = $projects->getCollection()->mapWithKeys(function (Pt2Project $project) use ($request, $showAllLops): array {
            $showAllForProject = $showAllLops && (int) $request->project_id === (int) $project->id_pt2_project;

            return [$project->id_pt2_project => $showAllForProject ? $project->lops : $project->lops->take(10)];
        });
        // Ringkasan PID mencakup semua LOP. Detail BOQ dan teknisi hanya dipakai oleh baris yang dirender.
        (new EloquentCollection($visibleLopsByProject->flatten(1)->all()))->load([
            'boqItems:pt2_lop_id,designator,item_name,unit,quantity_plan',
            'assignment.teknisi',
        ]);

        $branches = Pt2Lop::query()
            ->when($untsel !== null, fn ($lops) => $lops->whereHas('project', fn ($project) => $project->forUntsel($untsel)))
            ->whereNotNull('branch')->where('branch', '!=', '')->distinct()->orderBy('branch')->pluck('branch');
        $assignableUsers = User::roleCode('teknisi')
            ->with('roleRef')->get(['id_user', 'name', 'role_id', 'mitra_name']);
        $pt2AssignmentCounts = DB::table('pt2_assignments')
            ->whereIn('teknisi_id', $assignableUsers->pluck('id_user'))
            ->selectRaw('teknisi_id, COUNT(*) AS assignment_count')
            ->groupBy('teknisi_id')
            ->pluck('assignment_count', 'teknisi_id');

        // Istilah disamakan dgn flow Reguler (Section BM) -- istilah lama
        // (preparation/progress/finish/dismantle/mancore/complete) tetap
        // dikenali di filter query (whereIn di bawah), tapi dropdown ini
        // hanya menampilkan istilah baru supaya tidak membingungkan user.
        $statusOptions = [
            'inisiasi' => 'Inisiasi',
            'survey' => 'Survey',
            'instalasi' => 'Instalasi',
            'finishing' => 'Finishing',
            'fi_ogp_golive' => 'FI-OGP Golive',
            'golive' => 'Go-Live',
            'drop' => 'Drop (Batal)',
        ];

        $programName = $untsel ? Pt2Project::PROGRAM_UNTSEL : 'PT 2';
        $programRoute = match ($untsel) {
            true => 'program.pt2-untsel',
            false => 'program.pt2',
            null => 'admin.pt2.index',
        };
        $importCategory = $untsel ? 'pt2_untsel' : 'pt2';

        return view('admin.pt2.index', compact(
            'projects', 'branches', 'assignableUsers', 'pt2AssignmentCounts', 'statusOptions', 'visibleLopsByProject',
            'programName', 'programRoute', 'importCategory'
        ));
    }

   /*
    |--------------------------------------------------------------------------
    | FUNGSI APPROVAL LIST (HALAMAN DAFTAR LOP YANG BUTUH REVIEW)
    |--------------------------------------------------------------------------
    */
    public function approvalList(Request $request)
    {
        // Default filter diarahkan ke 'active' (On Progress)
        $statusFilter = $request->input('status_filter', 'active');
        $search = $request->input('search');
        $region = $request->input('region');
        $branch = $request->input('branch');

        // Menggunakan tabel Pt2Lop sebagai basis
        $query = \App\Models\Pt2Lop::with([
            'project', 'assignment.teknisi', 'evidences', 'surveys', 'mancores', 'dismantles',
        ]);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('lop_name', 'like', "%{$search}%")
                  ->orWhere('id_ihld', 'like', "%{$search}%")
                  ->orWhereHas('project', function($qProj) use ($search) {
                      $qProj->where('pid', 'like', "%{$search}%")
                            ->orWhere('pid_sap', 'like', "%{$search}%");
                  });
            });
        }

        $regions = [
            'JATIM' => ['SIDOARJO', 'SURABAYA', 'MADIUN', 'JEMBER', 'LAMONGAN', 'MALANG'],
            'JATENG DIY' => ['YOGYAKARTA', 'SEMARANG', 'PURWOKERTO', 'PEKALONGAN', 'SURAKARTA', 'MAGELANG'],
            'BALNUS' => ['DENPASAR', 'KUPANG', 'MATARAM', 'FLORES']
        ];

        if ($region && isset($regions[strtoupper($region)])) {
            $query->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(branch)'), $regions[strtoupper($region)]);
        }

        if ($branch) {
            $query->whereRaw('UPPER(branch) = ?', [strtoupper($branch)]);
        }

        // ==========================================
        // LOGIKA TAB FILTER YANG AKURAT
        // ==========================================
        if ($statusFilter === 'pending') {
            // MENUNGGU REVIEW: Punya minimal 1 eviden berstatus 'pending'
            $query->whereHas('evidences', function($qEv) {
                $qEv->where('status', 'pending');
            });
                  
        } elseif ($statusFilter === 'completed') {
            // SELESAI: Sudah sampai tahap akhir (Mancore), atau sudah dikirim ke SDI, atau Go-Live
            $query->where(function($q) {
                // 'fi_ogp_golive' = istilah baru (Section BM); done/mancore/complete
                // tetap dicek utk baris lama yang belum sempat ter-backfill.
                $q->whereIn('status_progress', ['fi_ogp_golive', 'done', 'mancore', 'complete'])
                  ->orWhere('is_golive', 1)
                  ->orWhereIn('sdi_approval_status', ['pending', 'approved']);
            });

        } elseif ($statusFilter === 'active') {
            // ON PROGRESS: 
            // 1. TIDAK ada eviden pending
            // 2. Belum masuk tahap Selesai/Go-Live
            // 3. SUDAH ADA AKTIVITAS (Telah upload foto eviden / survey) -> LOP Kosong disembunyikan
            $query->whereDoesntHave('evidences', function($qEv) {
                $qEv->where('status', 'pending');
            })->where(function($q) {
                $q->whereNotIn('status_progress', ['fi_ogp_golive', 'done', 'mancore', 'complete'])
                  ->orWhereNull('status_progress');
            })->where(function($q) {
                $q->whereNull('sdi_approval_status')
                  ->orWhereNotIn('sdi_approval_status', ['pending', 'approved']);
            })->where(function($q) {
                $q->where('is_golive', 0)
                  ->orWhereNull('is_golive');
            })->where(function($q) {
                // KUNCI PERBAIKAN: Menjamin hanya LOP yang sudah diisi teknisi yang muncul
                $q->whereHas('evidences')
                  ->orWhereHas('surveys');
            });
        }

        $lops = $query->orderBy('updated_at', 'desc')->paginate(10)->withQueryString();

        $branches = \App\Models\Pt2Lop::whereNotNull('branch')->where('branch', '!=', '')->distinct()->orderBy('branch')->pluck('branch');

        return view('admin.pt2.approval-list', compact('lops', 'branches'));
    }
    

    /*
    |--------------------------------------------------------------------------
    | FUNGSI REVIEW KELENGKAPAN PER LOP (Suntik Data ke Blade Lama)
    |--------------------------------------------------------------------------
    */

    public function review($lop_id)
    {
        $lop = Pt2Lop::with(['project', 'assignment.teknisi', 'evidences', 'surveys'])->findOrFail($lop_id);

        // Trik agar file Blade lama Anda tetap jalan tanpa error
        $project = $lop->project;
        $project->lop = $lop; 
        $project->evidences = $lop->evidences; 
        $project->assignment = $lop->assignment; 
        $project->pt2Survey = $lop->surveys()->first(); 

        $survey = $project->pt2Survey;
        $mode = $survey ? $survey->mode : 'A';
        
        $requiredEvidences = [];
        if ($mode === 'A') {
            $requiredEvidences = ['power_in' => 'Foto Eviden Power IN', 'power_out' => 'Foto Eviden Power OUT'];
        } elseif ($mode === 'B') {
            $requiredEvidences = [
                'base_tray_feeder' => 'Foto Eviden Base Tray Feeder', 
                'base_tray_distribusi' => 'Foto Eviden Base Tray Distribusi',
                'power_in_feeder' => 'Foto Power IN Feeder', 
                'power_out_splitter' => 'Foto Power OUT Splitter Ex'
            ];
        } elseif ($mode === 'C') {
            $requiredEvidences = [
                'base_tray_feeder' => 'Foto Eviden Base Tray Feeder', 
                'base_tray_distribusi' => 'Foto Eviden Base Tray Distribusi'
            ];
        } else {
            $requiredEvidences = ['survey' => 'Foto Eviden Survey Lapangan'];
        }

        return view('admin.pt2.review', compact('project', 'mode', 'requiredEvidences'));
    }

    public function approveSurvey(Request $request, $lop_id)
    {
        $survey = SurveyPt2::where('pt2_lop_id', $lop_id)->firstOrFail();
        $survey->update(['pm_approval_status' => 'approved']);
        return back()->with('success', 'Data Survey lapangan berhasil disetujui!');
    }

    public function rejectSurvey(Request $request, $lop_id)
    {
        $request->validate(['kendala_note' => 'required|string']);
        $survey = SurveyPt2::where('pt2_lop_id', $lop_id)->firstOrFail();
        $survey->update([
            'pm_approval_status' => 'rejected',
            'kendala_note' => $request->kendala_note,
            'has_kendala' => 1
        ]);
        return back()->with('success', 'Data Survey ditolak dan dikembalikan ke Teknisi.');
    }

    public function resetSurvey($lop_id)
    {
        $survey = SurveyPt2::where('pt2_lop_id', $lop_id)->firstOrFail();
        $survey->update(['pm_approval_status' => 'pending']);
        return back()->with('success', 'Status Survey berhasil diatur ulang menjadi Pending.');
    }

    public function reviewInstalasi($lop_id)
    {
        $lop = Pt2Lop::with(['project', 'assignment.teknisi', 'evidences'])->findOrFail($lop_id);
        
        $project = $lop->project;
        $project->lop = $lop;
        $project->evidences = $lop->evidences;
        $project->assignment = $lop->assignment;

        return view('admin.pt2.instalasi', compact('project'));
    }

    public function reviewRedaman($lop_id)
    {
        $lop = Pt2Lop::with(['project', 'assignment.teknisi', 'evidences'])->findOrFail($lop_id);
        
        $project = $lop->project;
        $project->lop = $lop;
        $project->evidences = $lop->evidences;
        $project->assignment = $lop->assignment;

        return view('admin.pt2.redaman', compact('project'));
    }

    public function reviewDismantle($lop_id)
    {
        $lop = Pt2Lop::with(['project', 'assignment.teknisi', 'evidences'])->findOrFail($lop_id);
        
        $project = $lop->project;
        $project->lop = $lop;
        $project->evidences = $lop->evidences;
        $project->assignment = $lop->assignment;

        // Tarik data dismantle dari tabel dismantles_pt2
        $dismantles = DismantlePt2::where('pt2_lop_id', $lop_id)->get();

        return view('admin.pt2.dismantle', compact('project', 'dismantles'));
    }

    public function reviewMancore($lop_id)
    {
        $lop = Pt2Lop::with(['project', 'assignment.teknisi'])->findOrFail($lop_id);

        $project = $lop->project;
        $project->lop = $lop;
        $project->assignment = $lop->assignment;
        $project->pt2Mancore = MancorePt2::where('pt2_lop_id', $lop_id)->first();

        // Gate untuk tombol "Generate Berkas" BAUT: hanya aktif jika SEMUA
        // eviden PT2 pada LOP ini sudah berstatus approved.
        $totalEvidence = Pt2Evidence::where('pt2_lop_id', $lop_id)->count();
        $pendingOrRejected = Pt2Evidence::where('pt2_lop_id', $lop_id)
            ->where('status', '!=', 'approved')
            ->count();
        $bautEvidenceReady = $totalEvidence > 0 && $pendingOrRejected === 0;

        return view('admin.pt2.mancore', compact('project', 'bautEvidenceReady'));
    }

    /*
    |--------------------------------------------------------------------------
    | FUNGSI GO-LIVE (SDI) - PER LOP
    |--------------------------------------------------------------------------
    */
    public function sendToSdi($lop_id)
    {
        $lop = Pt2Lop::findOrFail($lop_id);
        $previousStatus = $lop->sdi_approval_status;

        // Update status spesifik LOP untuk masuk antrean SDI.
        // Revisi (permintaan user, dibatalkan lagi di revisi lanjutan):
        // `fi_completed_at` SEMPAT diisi di sini, tapi user membatalkan --
        // kolom "Tanggal FI" PT 2 balik pakai `updated_at` (spt "Tanggal
        // Send" lama), jadi `fi_completed_at` TIDAK perlu ditulis lagi di
        // sini. Kolom `pt2_lops.fi_completed_at` sendiri dibiarkan ada di
        // DB (tidak dihapus), cuma sudah tidak diisi/dipakai lagi.
        $lop->update([
            'sdi_approval_status' => 'pending',
            'updated_at' => now(),
        ]);

        ProjectActivityService::log([
            'project_id' => $lop->pt2_project_id,
            'lop_id' => $lop->id_pt2_lop,
            'activity_type' => 'send_to_sdi_pt2',
            'title' => 'LOP PT 2 Dikirim ke SDI',
            'description' => 'Admin mengirim LOP PT 2 untuk proses verifikasi Golive oleh SDI.',
            'stage' => 'fi_ogp_golive',
            'status_before' => $previousStatus,
            'status_after' => 'pending',
        ]);

        if ($previousStatus !== 'pending') {
            $lop->loadMissing('project');
            \App\Services\TelegramWebhookEventService::publishSdiVerificationRequested(
                'PT2',
                (int) $lop->pt2_project_id,
                (int) $lop->id_pt2_lop,
                (string) ($lop->project?->project_name ?? 'Project PT2'),
                $lop->lop_name,
                auth()->user(),
                ['is_pt2' => true],
            );
        }

        return back()->with('success', 'LOP berhasil dikirim ke SDI untuk proses Go-Live.');
    }

    /*
    |--------------------------------------------------------------------------
    | FUNGSI APPROVE / REJECT EVIDEN KHUSUS PT2
    |--------------------------------------------------------------------------
    */
    public function approveEvidencePt2($id_pt2_evidence)
    {
        $evidence = Pt2Evidence::findOrFail($id_pt2_evidence);

        $oldStatus = $evidence->status;
        $evidence->status = 'approved';
        $evidence->review_note = null;
        $evidence->save();

        ProjectActivityService::log([
            'project_id' => $evidence->pt2_project_id,
            'lop_id' => $evidence->pt2_lop_id,
            'evidence_id' => $evidence->id_pt2_evidence,
            'activity_type' => 'approve_evidence_pt2',
            'title' => 'Eviden PT2 Disetujui',
            'description' => 'Admin menyetujui eviden PT2 kategori: ' . $evidence->evidence_type,
            'stage' => $evidence->stage,
            'status_before' => $oldStatus,
            'status_after' => 'approved',
            'meta' => [
                'evidence_type' => $evidence->evidence_type,
            ],
        ]);

        return back()->with('success', 'Eviden PT2 berhasil disetujui.');
    }

    public function rejectEvidencePt2(Request $request, $id_pt2_evidence)
    {
        $request->validate([
            'review_note' => 'required|string',
        ]);

        $evidence = Pt2Evidence::with(['uploader', 'project', 'lop'])->findOrFail($id_pt2_evidence);

        $oldStatus = $evidence->status;
        $evidence->status = 'rejected';
        $evidence->review_note = $request->review_note;
        $evidence->save();

        ProjectActivityService::log([
            'project_id' => $evidence->pt2_project_id,
            'lop_id' => $evidence->pt2_lop_id,
            'evidence_id' => $evidence->id_pt2_evidence,
            'activity_type' => 'reject_evidence_pt2',
            'title' => 'Eviden PT2 Ditolak',
            'description' => 'Admin menolak eviden PT2. Catatan: ' . $request->review_note,
            'stage' => $evidence->stage,
            'status_before' => $oldStatus,
            'status_after' => 'rejected',
        ]);

        // WEBHOOK EVENT: eviden PT2 direject -- event pribadi utk teknisi pengunggah.
        if ($evidence->uploader) {
            \App\Services\TelegramWebhookEventService::publishToUser(
                $evidence->uploader,
                'evidence_rejected',
                'Eviden PT2 Ditolak',
                "Eviden {$evidence->evidence_type} pada tahap {$evidence->stage} untuk " . ($evidence->project->project_name ?? '-') . ' (LOP ' . ($evidence->lop->lop_name ?? $evidence->pt2_lop_id) . ') ditolak oleh Admin. Catatan: "' . $request->review_note . '"',
                [
                    'evidence_id' => $evidence->id_pt2_evidence,
                    'stage' => $evidence->stage,
                    'evidence_type' => $evidence->evidence_type,
                    'project_name' => $evidence->project->project_name ?? null,
                    'lop_name' => $evidence->lop->lop_name ?? null,
                    'review_note' => $request->review_note,
                    'is_pt2' => true,
                ],
                ['project_id' => $evidence->pt2_project_id, 'lop_id' => $evidence->pt2_lop_id]
            );
        }

        return back()->with('success', 'Eviden PT2 berhasil ditolak.');
    }

    public function resetEvidencePt2($id_pt2_evidence)
    {
        $evidence = Pt2Evidence::findOrFail($id_pt2_evidence);
        
        $evidence->update([
            'status' => 'pending',
            'review_note' => null,
        ]);

        return back()->with('success', 'Status Eviden PT2 berhasil di-reset menjadi pending.');
    }

    public function bulkApprovePt2(Request $request)
    {
        $request->validate([
            'evidence_ids' => 'required|array',
            'evidence_ids.*' => 'exists:pt2_evidences,id_pt2_evidence',
        ]);

        Pt2Evidence::whereIn('id_pt2_evidence', $request->evidence_ids)
            ->update([
                'status' => 'approved',
                'review_note' => null 
            ]);

        return back()->with('success', count($request->evidence_ids) . ' Eviden PT2 berhasil disetujui sekaligus.');
    }

    /*
    |--------------------------------------------------------------------------
    | FUNGSI TRACKING & REVIEW LOP PT 2
    |--------------------------------------------------------------------------
    */
    public function tracking($id)
    {
        // Ambil data LOP beserta relasi project, teknisi, eviden, dan survey
        $lop = \App\Models\Pt2Lop::with([
            'project',
            'assignment.teknisi',
            'evidences',
            'surveys'
        ])->findOrFail($id);

        // Ambil data project sebagai parent (opsional, jika blade tracking Anda membutuhkannya)
        $project = $lop->project;

        return view('admin.pt2.tracking', compact('lop', 'project'));
    }
}
