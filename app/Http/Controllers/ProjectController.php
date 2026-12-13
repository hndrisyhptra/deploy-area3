<?php

namespace App\Http\Controllers;

use App\Models\BoqItem;
use App\Models\Customer;
use App\Models\Designator;
use App\Models\Evidence;
use App\Models\EvidenceRevisionHistory;
use App\Models\Lop;
use App\Models\LopGoliveSubmission;
use App\Models\LopMeasurementCheck;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectActivityLog;
use App\Models\ProjectAssignment;
use App\Models\ProjectStage;
use App\Models\Pt3Preparation;
use App\Models\User;
use App\Services\DatabaseSchemaInspector;
use App\Services\LopClosingWorkflow;
use App\Services\ProjectActivityService;
use App\Services\ProjectKml;
use App\Services\Pt3MitraEvidenceFlow;
use App\Services\Pt3FinishingLabeling;
use App\Services\Pt3InstallationPreparation;
use App\Services\Pt3PreparationWorkflow;
use App\Services\TelegramWebhookEventService;
use App\View\Pt3ExecutionReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        // Role super_tif tidak boleh melihat project program Konstruksi
        // Eksternal sama sekali (listing, filter dropdown, maupun stat card).
        $isSuperTif = auth()->user()?->role === 'super_tif';

        $query = Project::with([
            'boqItems',
            'assignment.waspang',
            'assignment.teknisi',
            'lops',
        ]);

        if ($isSuperTif) {
            $query->whereRaw('UPPER(TRIM(program)) != ?', ['KONSTRUKSI EKSTERNAL']);
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('pid', 'like', "%{$search}%")
                    ->orWhere('pid_sap', 'like', "%{$search}%")
                    ->orWhereHas('lop', function ($lop) use ($search) {
                        $lop->where('sto', 'like', "%{$search}%")
                            ->orWhere('branch', 'like', "%{$search}%")
                            ->orWhere('mitra_name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('program')) {
            $query->where('program', $request->program);
        }

        if ($request->filled('branch')) {
            $query->whereHas('lop', function ($lop) use ($request) {
                $lop->where('branch', $request->branch);
            });
        }

        $perPage = $request->input('per_page', 10);
        $projects = $query
            ->latest('updated_at')
            ->paginate($perPage) // <-- Gunakan variabel $perPage
            ->onEachSide(1)      // <-- membatasi angka pagination
            ->withQueryString();

        $projects->getCollection()->each(function (Project $project): void {
            $project->setRelation('lop', $project->lops->first());
        });

        $stages = ProjectStage::query()->get();
        $stagesByCode = $stages->keyBy('code');
        $progressSummaries = $projects->getCollection()->mapWithKeys(function (Project $project) use ($stagesByCode): array {
            $lop = $project->lop;
            $stage = $lop ? $stagesByCode->get($lop->status_progress) : null;
            $effectiveStage = $stage;

            if ($stage && ($stage->is_pause_type || $stage->is_terminal) && $lop?->status_progress_before_hold) {
                $effectiveStage = $stagesByCode->get($lop->status_progress_before_hold) ?? $stage;
            }
            if ($effectiveStage?->code === 'drm' && $effectiveStage->label !== 'DRM') {
                $effectiveStage = $stagesByCode->get('perizinan') ?? $effectiveStage;
            }
            if ($lop && ! $stage) {
                return [$project->id_project => $project->progressSummary()];
            }

            $sequence = $effectiveStage?->sequence;

            return [$project->id_project => [
                'progress' => $sequence !== null ? (int) round((($sequence - 1) / 10) * 100) : 0,
                'stageLabel' => $effectiveStage?->label ?? 'Persiapan',
                'effectiveStageLabel' => $effectiveStage?->label ?? 'Persiapan',
                'effectiveStageColor' => $effectiveStage?->color,
                'effectiveStageCode' => $effectiveStage?->code,
                'isHold' => (bool) ($stage?->is_pause_type),
                'isDrop' => (bool) ($stage?->is_terminal),
            ]];
        });

        $programsQuery = Project::whereNotNull('program')
            ->where('program', '!=', '');
        if ($isSuperTif) {
            $programsQuery->whereRaw('UPPER(TRIM(program)) != ?', ['KONSTRUKSI EKSTERNAL']);
        }
        $programs = $programsQuery
            ->distinct()
            ->orderBy('program')
            ->pluck('program');

        $branches = Lop::whereNotNull('branch')
            ->where('branch', '!=', '')
            ->distinct()
            ->orderBy('branch')
            ->pluck('branch');

        $assignableUsers = User::roleCode(['waspang', 'teknisi'])
            ->with('roleRef')->get(['id_user', 'name', 'role_id', 'mitra_name']);
        $assignmentCounts = collect();
        if ($assignableUsers->isNotEmpty()) {
            $userIds = $assignableUsers->pluck('id_user');
            $waspangAssignments = DB::table('pro_assign')
                ->selectRaw('project_id, waspang_id AS user_id')
                ->whereIn('waspang_id', $userIds);
            $teknisiAssignments = DB::table('pro_assign')
                ->selectRaw('project_id, teknisi_id AS user_id')
                ->whereIn('teknisi_id', $userIds);
            $assignmentCounts = DB::query()
                ->fromSub($waspangAssignments->union($teknisiAssignments), 'assigned_projects')
                ->selectRaw('user_id, COUNT(DISTINCT project_id) AS active_count')
                ->groupBy('user_id')
                ->pluck('active_count', 'user_id');
        }

        $statBaseQuery = Project::query();
        if ($isSuperTif) {
            $statBaseQuery->whereRaw('UPPER(TRIM(program)) != ?', ['KONSTRUKSI EKSTERNAL']);
        }
        $totalProject = (clone $statBaseQuery)->count();
        $activeProject = (clone $statBaseQuery)->whereHas('lops', function ($lopQuery) {
            $lopQuery->whereNotIn('status_progress', ['drop', 'golive']);
        })->count();
        $completedProject = (clone $statBaseQuery)->whereHas('lops', function ($lopQuery) {
            $lopQuery->where('status_progress', 'golive');
        })->count();
        $waitingUt = (clone $statBaseQuery)->whereHas('lops', function ($lopQuery) {
            $lopQuery->where('status_progress', 'fi_ogp_golive');
        })->count();

        return view('admin.projects.index', compact(
            'projects',
            'programs',
            'branches',
            'assignableUsers',
            'assignmentCounts',
            'progressSummaries',
            'totalProject',
            'activeProject',
            'waitingUt',
            'completedProject'
        ));
    }

    public function assignWaspang(Request $request)
    {
        $request->validate([
            'project_id' => 'required',
            'assigned_user_id' => 'required|exists:users,id_user', // Menggunakan nama universal
        ]);

        $this->ensureLegacyAssignment($request->project_id);

        $oldAssignment = ProjectAssignment::where('project_id', $request->project_id)->first();
        $targetUser = User::where('id_user', $request->assigned_user_id)->first();

        // Siapkan data yang akan di-update
        $dataToUpdate = [
            'assigned_by' => auth()->user()->id_user,
        ];

        // Pengecekan otomatis!
        // FIX (2026-09-08): sebelumnya assign salah satu role (waspang/teknisi)
        // otomatis meng-null-kan role yang satunya (assign waspang menghapus
        // teknisi yang sudah ada, dan sebaliknya) -- padahal keduanya bisa
        // ter-assign bersamaan di satu project. Sekarang hanya kolom milik
        // role yang sedang di-assign yang diisi; role yang lain (kalau sudah
        // ada) TIDAK disentuh sama sekali, karena updateOrCreate cuma
        // meng-update kolom yang ada di $dataToUpdate.
        if ($targetUser->role === 'teknisi') {
            $dataToUpdate['teknisi_id'] = $targetUser->id_user;
        } else {
            $dataToUpdate['waspang_id'] = $targetUser->id_user;
        }

        ProjectAssignment::updateOrCreate(
            ['project_id' => $request->project_id],
            $dataToUpdate
        );

        $lop = Lop::where('project_id', $request->project_id)->first();

        /*
        |--------------------------------------------------------------------------
        | STAGE 4c: assign Waspang -> LOP pindah dari 'inisiasi' ke 'survey'.
        |--------------------------------------------------------------------------
        | Hanya untuk LOP reguler (bukan PT2) yang MASIH PERSIS di 'inisiasi'
        | (sequence 1) -- kalau sudah lebih maju (mis. reassign waspang lain
        | di tengah jalan) posisi LOP TIDAK disentuh/dimundurkan.
        */
        if ($lop && $targetUser->role === 'waspang') {
            $programSap = strtoupper($lop->program_sap ?? '');
            $isPt2 = str_contains($programSap, 'PT2') || str_contains($programSap, 'PT-2') || str_contains($programSap, 'PT 2');

            if (! $isPt2 && $lop->status_progress === 'inisiasi') {
                $lop->advanceStage('survey', auth()->id());
            }
        }

        // LOGGING DINAMIS
        $roleTitle = ucfirst($targetUser->role); // 'Teknisi' atau 'Waspang'
        $isReassign = ($oldAssignment && ($oldAssignment->waspang_id || $oldAssignment->teknisi_id));

        ProjectActivityService::log([
            'project_id' => $request->project_id,
            'lop_id' => $lop?->id_lop,
            'target_user_id' => $targetUser->id_user,
            'activity_type' => $isReassign ? 'reassign_'.$targetUser->role : 'assign_'.$targetUser->role,
            'title' => $isReassign ? "Reassign {$roleTitle}" : "Assign {$roleTitle}",
            'description' => "Project di-assign ke {$roleTitle} ".$targetUser->name,
            'status_before' => $isReassign ? 'assigned' : 'unassigned',
            'status_after' => 'assigned',
            'meta' => [
                "old_{$targetUser->role}_id" => $targetUser->role === 'teknisi' ? $oldAssignment?->teknisi_id : $oldAssignment?->waspang_id,
                "new_{$targetUser->role}_id" => $targetUser->id_user,
                "new_{$targetUser->role}_name" => $targetUser->name,
            ],
        ]);

        // WEBHOOK EVENT: project baru di-assign -- event pribadi utk waspang/teknisi.
        $projectForNotif = Project::find($request->project_id);
        TelegramWebhookEventService::publishToUser(
            $targetUser,
            'project_assigned',
            $isReassign ? 'Project Di-assign Ulang' : 'Project Baru Ditugaskan',
            "Anda ditugaskan sebagai {$roleTitle} untuk project ".($projectForNotif->project_name ?? '-').' ('.($projectForNotif->pid ?? '-').').',
            [
                'project_name' => $projectForNotif->project_name ?? null,
                'pid' => $projectForNotif->pid ?? null,
                'role_assigned_as' => $targetUser->role,
                'is_reassign' => $isReassign,
            ],
            ['project_id' => $request->project_id]
        );

        return back()->with('success', 'Assignment berhasil disimpan');
    }

    public function removeAssign($project)
    {
        $this->ensureLegacyAssignment($project);
        $oldAssignment = ProjectAssignment::where('project_id', $project)->first();

        // Hapus Assignment
        ProjectAssignment::where('project_id', $project)->delete();

        $lop_id = Lop::where('project_id', $project)->value('id_lop');

        // Logging Hapus Waspang
        if ($oldAssignment && $oldAssignment->waspang_id) {
            ProjectActivityService::log([
                'project_id' => $project,
                'lop_id' => $lop_id,
                'target_user_id' => $oldAssignment->waspang_id,
                'activity_type' => 'remove_assignment',
                'title' => 'Assignment Waspang Dihapus',
                'description' => 'Assignment Waspang dihapus dari project.',
                'status_before' => 'assigned',
                'status_after' => 'unassigned',
                'meta' => ['old_waspang_id' => $oldAssignment->waspang_id],
            ]);
        }

        // Logging Hapus Teknisi
        if ($oldAssignment && $oldAssignment->teknisi_id) {
            ProjectActivityService::log([
                'project_id' => $project,
                'lop_id' => $lop_id,
                'target_user_id' => $oldAssignment->teknisi_id,
                'activity_type' => 'remove_teknisi_assignment',
                'title' => 'Assignment Teknisi Dihapus',
                'description' => 'Assignment Teknisi dihapus dari project.',
                'status_before' => 'assigned',
                'status_after' => 'unassigned',
                'meta' => ['old_teknisi_id' => $oldAssignment->teknisi_id],
            ]);
        }

        return back()->with('success', 'Assignment berhasil dihapus');
    }

    public function show($id)
    {
        $project = Project::with([
            'boqItems',
            'assignments.waspang',
            'evidences',
        ])->findOrFail($id);

        return view('admin.projects.show', compact('project'));
    }

    // CRUD PROJECT
    public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id_customer',
            'project_name' => 'required|string|max:255',
            'branch' => 'required|string|max:255',
            'sto' => 'required|string|max:20',
            'mitra_name' => 'nullable|string|max:100',
            'jenis_eksekusi' => 'nullable|in:plan,survey,ogp,finish',
            'designator_id' => 'nullable|array',
            'designator_id.*' => 'nullable|exists:designators,id_designator',
            'boq_qty' => 'nullable|array',
            'boq_qty.*' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();

        try {

            $project = Project::create([
                'customer_id' => $request->customer_id,
                'project_name' => $request->project_name,
                'branch' => $request->branch,
                'sto' => $request->sto,
                'mitra_name' => $request->mitra_name,
                'jenis_eksekusi' => $request->jenis_eksekusi,
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'location_address' => $request->location_address,
            ]);

            if ($request->has('designator_id')) {

                foreach ($request->designator_id as $index => $designatorId) {

                    if (! $designatorId) {
                        continue;
                    }

                    $qty = $request->boq_qty[$index] ?? 0;

                    if ($qty === null || $qty === '') {
                        $qty = 0;
                    }

                    $designator = Designator::forCustomer($project->customer_id)
                        ->where('id_designator', $designatorId)
                        ->first();

                    if (! $designator) {
                        continue;
                    }

                    BoqItem::create([
                        'project_id' => $project->id_project,
                        'designator_id' => $designator->id_designator,
                        'designator' => $designator->designator,
                        'item_name' => $designator->item_name,
                        'unit' => $designator->unit,
                        'quantity_plan' => $qty,
                        'quantity_actual' => 0,
                    ]);
                }
            }

            DB::commit();

            return back()->with('success', 'LOP dan item BOQ berhasil dibuat');

        } catch (\Throwable $e) {

            DB::rollBack();

            return back()->with('error', 'Gagal menyimpan LOP: '.$e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $this->ensureLegacyAssignment($id);
        $project = Project::findOrFail($id);

        $request->validate([
            'customer_id' => 'nullable|exists:customers,id_customer',
            'project_name' => 'required|string|max:255',
            'branch' => 'nullable|string|max:255',
            'sto' => 'nullable|string|max:20',
            'mitra_name' => 'nullable|string|max:100',
        ]);

        $project->update([
            'customer_id' => $request->input('customer_id', $project->customer_id),
            'project_name' => $request->project_name,
            'branch' => $request->branch,
            'sto' => $request->sto,
            'mitra_name' => $request->mitra_name,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'location_address' => $request->location_address,
        ]);

        /*
        |--------------------------------------------------------------------------
        | SINKRONISASI & UPDATE BOQ LAMA
        |--------------------------------------------------------------------------
        */
        if ($request->existing_boq_id) {
            foreach ($request->existing_boq_id as $index => $boqId) {

                $updateData = [
                    'quantity_plan' => $request->existing_qty[$index] ?? 0,
                ];

                // Tangkap perubahan designator baru jika user mengubah dropdown
                if (isset($request->existing_designator_id[$index]) && ! empty($request->existing_designator_id[$index])) {
                    $newDesignatorId = $request->existing_designator_id[$index];

                    $designator = Designator::where('id_designator', $newDesignatorId)->first();

                    if ($designator) {
                        $updateData['designator_id'] = $designator->id_designator;
                        $updateData['designator'] = $designator->designator;
                        $updateData['item_name'] = $designator->item_name;
                        $updateData['unit'] = $designator->unit;
                    }
                }

                BoqItem::where('id_boq', $boqId)
                    ->where('project_id', $project->id_project)
                    ->update($updateData);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | TAMBAH DESIGNATOR BARU DARI MODAL EDIT
        |--------------------------------------------------------------------------
        */
        if ($request->designator_id) {
            $lop = $project->lop;

            foreach ($request->designator_id as $index => $designatorId) {
                if (! $designatorId) {
                    continue;
                }

                $designator = Designator::where('id_designator', $designatorId)->first();
                if (! $designator) {
                    continue;
                }

                // Cek duplicate BOQ di dalam project ini
                $exists = BoqItem::where('project_id', $project->id_project)
                    ->where('designator_id', $designator->id_designator)
                    ->exists();

                if ($exists) {
                    continue;
                }

                BoqItem::create([
                    'project_id' => $project->id_project,
                    'lop_id' => $lop?->id_lop,
                    'designator_id' => $designator->id_designator,
                    'designator' => $designator->designator,
                    'item_name' => $designator->item_name,
                    'unit' => $designator->unit,
                    'quantity_plan' => $request->boq_qty[$index] ?? 0,
                    'quantity_actual' => 0,
                ]);
            }
        }

        return back()->with('success', 'Project dan BOQ berhasil diperbarui');
    }

    public function destroy($id)
    {
        $this->ensureLegacyAssignment($id);
        $project = Project::findOrFail($id);
        $project->delete();

        return back()->with('success', 'Project berhasil dihapus');
    }

    // FUNGSI KHUSUS MENGHAPUS ITEM DESIGNATOR SATUAN
    public function destroyBoq(Request $request, $id)
    {
        $boqItem = BoqItem::findOrFail($id);

        // Opsional: Cek jika BOQ sudah memiliki eviden, cegah penghapusan
        if ($boqItem->quantity_actual > 0) {
            return back()
                ->with('error', 'Item ini tidak bisa dihapus karena sudah memiliki progres aktual lapangan.')
                ->with('reopen_lop', $request->input('reopen_lop'));
        }

        $boqItem->delete();

        return back()
            ->with('success', 'Item Designator berhasil dihapus dari project.')
            ->with('reopen_lop', $request->input('reopen_lop'));
    }

    public function importCsv(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id_customer',
            'csv_file' => 'required|file|mimes:csv,txt',
        ]);

        $file = fopen($request->file('csv_file')->getRealPath(), 'r');

        $header = fgetcsv($file);

        $requiredHeader = [
            'project_name',
            'branch',
            'sto',
            'mitra_name',
            'jenis_eksekusi',
            'status_progress',
        ];

        if ($header !== $requiredHeader) {
            fclose($file);

            return back()->with(
                'error',
                'Format header CSV tidak sesuai'
            );
        }

        $allowedJenis = ['kemitraan', 'swakelola', 'turnkey'];
        $allowedStatus = ProjectStage::active()->pluck('code')->all();

        $total = 0;

        while (($row = fgetcsv($file)) !== false) {

            if (count($row) < 6) {
                continue;
            }

            $jenisEksekusi = strtolower(trim($row[4]));
            $statusProgress = strtolower(trim($row[5]));

            if (! in_array($jenisEksekusi, $allowedJenis)) {
                continue;
            }

            if (! in_array($statusProgress, $allowedStatus, true)) {
                continue;
            }

            DB::transaction(function () use ($request, $row, $jenisEksekusi, $statusProgress) {
                $project = Project::create([
                    'customer_id' => $request->customer_id,
                    'project_name' => trim($row[0]),
                    'branch' => trim($row[1]),
                    'sto' => trim($row[2]),
                    'mitra_name' => trim($row[3]),
                    'execution_type' => $jenisEksekusi,
                ]);

                Lop::create([
                    'project_id' => $project->id_project,
                    'lop_name' => trim($row[0]),
                    'branch' => trim($row[1]),
                    'sto' => trim($row[2]),
                    'mitra_name' => trim($row[3]),
                    'status_progress' => $statusProgress,
                ]);
            });

            $total++;
        }

        fclose($file);

        return back()->with(
            'success',
            $total.' project berhasil diimport'
        );
    }

    // APPROVAL FROM ADMIN
    public function approvalIndex(Request $request)
    {
        $search = $request->search;
        // Default kita arahkan ke pending agar Admin langsung fokus ke kerjaan
        $statusFilter = $request->input('status_filter', 'pending');
        $myKawal = $request->input('my_kawal', '0');
        $programFilter = $request->program;
        $branchFilter = $request->branch;

        $allowedPrograms = ['OSP', 'HEM', 'OLO', 'NODE B'];
        $hasPreparation = app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations');
        $isGoDeployReview = $hasPreparation && $request->user()?->role === 'waspang_tif';
        $reviewEvidence = static function (Builder $evidence) use ($isGoDeployReview): void {
            if ($isGoDeployReview) {
                $evidence->where(fn (Builder $active) => $active
                    ->whereIn('stage', ['instalasi', 'pengukuran', 'finishing'])
                    ->orWhere(Pt3InstallationPreparation::constrainReviewEvidence(...)));
            }
        };
        $approvedEvidence = fn (Builder $evidence) => $evidence->tap($reviewEvidence)->where('status', 'approved');
        $outstandingEvidence = fn (Builder $evidence) => $evidence->tap($reviewEvidence)
            ->where(fn (Builder $status) => $status->where('status', '!=', 'approved')->orWhereNull('status'));

        $query = Project::whereHas('evidences', $reviewEvidence)
            ->where(function ($q) use ($allowedPrograms) {
                $q->whereIn('program', $allowedPrograms)
                    ->orWhereHas('lop', function ($sub) use ($allowedPrograms) {
                        $sub->whereIn('program_sap', $allowedPrograms);
                    });
            });

        if ($hasPreparation) {
            $preparations = Pt3Preparation::select('project_id');
            if ($isGoDeployReview) {
                $query->whereIn('projects.id_project', $preparations->forDistrict($request->user())->where('review_status', 'assigned'));
            } else {
                $query->whereNotIn('projects.id_project', $preparations);
            }
        }

        // Definisi tab Approval Konstruksi:
        // - Menunggu Review: belum ada satu pun eviden yang di-approve Admin.
        // - On Progress: sudah ada minimal satu approval, tetapi belum memenuhi
        //   syarat Selesai (termasuk jika masih ada pending/rejected).
        // - Selesai: seluruh eviden approved DAN LOP benar-benar Golive 100%.

        $applyPendingFilter = fn (Builder $projects) => $projects->whereDoesntHave('evidences', $approvedEvidence);

        $applyNotGoliveFilter = function ($lopQuery) {
            $lopQuery->where(function ($statusQuery) {
                $statusQuery->where('status_progress', '!=', 'golive')
                    ->orWhereNull('status_progress')
                    ->orWhere('is_golive', '!=', true)
                    ->orWhereNull('is_golive');
            });
        };

        $applyActiveFilter = fn (Builder $projects) => $projects->whereHas('evidences', $approvedEvidence)
            ->where(fn (Builder $notComplete) => $notComplete
                ->whereHas('lops', $applyNotGoliveFilter)
                ->orWhereHas('evidences', $outstandingEvidence));

        $applyCompleteFilter = fn (Builder $projects) => $projects->whereHas('lops')
            ->whereDoesntHave('lops', $applyNotGoliveFilter)
            ->whereDoesntHave('evidences', $outstandingEvidence);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhere('execution_type', 'like', "%{$search}%")
                    ->orWhereHas('lop', function ($lopQ) use ($search) {
                        $lopQ->where('sto', 'like', "%{$search}%")
                            ->orWhere('branch', 'like', "%{$search}%")
                            ->orWhere('mitra_name', 'like', "%{$search}%")
                            ->orWhere('program_sap', 'like', "%{$search}%")
                            ->orWhere('id_ihld', 'like', "%{$search}%");
                    })
                    ->orWhereHas('assignment.waspang', function ($waspangQ) use ($search) {
                        $waspangQ->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // Semua filter, termasuk pencarian, tetap tunduk pada tab yang aktif.
        // Dengan begitu hasil pencarian tidak mencampur status antar-tab.
        $query->when($myKawal == '1', function ($q) {
            $q->whereHas('assignment', function ($sub) {
                $sub->where('assigned_by', auth()->user()->id_user);
            });
        });

        $query->when($programFilter, function ($q) use ($programFilter) {
            $q->where(function ($subQ) use ($programFilter) {
                $subQ->where('program', $programFilter)
                    ->orWhereHas('lop', function ($subLop) use ($programFilter) {
                        $subLop->where('program_sap', $programFilter);
                    });
            });
        });

        $query->when($branchFilter, function ($q) use ($branchFilter) {
            $q->whereHas('lop', function ($sub) use ($branchFilter) {
                $sub->where('branch', $branchFilter);
            });
        });

        // Hitung jumlah LOP di tiap tab dengan kombinasi pencarian/filter
        // yang sama agar badge selalu merefleksikan data yang sedang dilihat.
        $pendingCountQuery = clone $query;
        $applyPendingFilter($pendingCountQuery);

        $activeCountQuery = clone $query;
        $applyActiveFilter($activeCountQuery);

        $completeCountQuery = clone $query;
        $applyCompleteFilter($completeCountQuery);

        $tabCounts = [
            'pending' => $pendingCountQuery->count(),
            'active' => $activeCountQuery->count(),
            'complete' => $completeCountQuery->count(),
        ];

        if ($statusFilter === 'pending') {
            $applyPendingFilter($query);
        } elseif ($statusFilter === 'complete') {
            $applyCompleteFilter($query);
        } elseif ($statusFilter === 'active') {
            $applyActiveFilter($query);
        }

        $projects = $query->with(['assignment.waspang', 'lop.stage', 'lop.stageBeforeHold'])
            ->withCount([
                'evidences as pending_evidence_count' => fn ($evidence) => $evidence->tap($reviewEvidence)->where('status', 'pending'),
                'evidences as approved_evidence_count' => $approvedEvidence,
                'evidences as rejected_evidence_count' => fn ($evidence) => $evidence->tap($reviewEvidence)->where('status', 'rejected'),
            ])
            ->latest('updated_at')->paginate(10)->withQueryString();

        $progressSummaries = $projects->getCollection()->mapWithKeys(
            fn (Project $project) => [$project->id_project => $project->listProgressSummary()],
        );

        $availableBranches = $request->user()?->role === 'waspang_tif'
            ? collect([\App\Models\Pt3Preparation::districtKey($request->user()->branch)])->filter()
            : Lop::whereNotNull('branch')->distinct()->pluck('branch');
        $availablePrograms = $allowedPrograms;

        return view('admin.evidences.approval', compact(
            'projects',
            'search',
            'availableBranches',
            'availablePrograms',
            'tabCounts',
            'progressSummaries',
            'statusFilter',
        ));
    }

    public function approveEvidence($id)
    {
        $evidence = Evidence::with(['project', 'boqItem'])->findOrFail($id);

        $this->processEvidenceApproval($evidence);

        return back()->with('success', 'Eviden berhasil diapprove');
    }

    private function processEvidenceApproval(Evidence $evidence): bool
    {
        if ($evidence->status === 'approved') {
            return false;
        }

        return DB::transaction(function () use ($evidence): bool {
            $preparation = app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations')
                ? Pt3Preparation::where('project_id', $evidence->project_id)->lockForUpdate()->first()
                : null;
            $managedLop = null;
            if ($preparation) {
                abort_unless($preparation->review_status === 'assigned', 403);
                app(Pt3PreparationWorkflow::class)->assertSingleLopProject($preparation);
                $managedLop = $preparation->lop()->lockForUpdate()->firstOrFail();
                $evidence = Evidence::whereKey($evidence->getKey())->lockForUpdate()->firstOrFail();
                abort_if($evidence->lop_id !== null && (int) $evidence->lop_id !== (int) $managedLop->getKey(), 403);
                if ($evidence->status === 'approved') {
                    return false;
                }
            }

            $evidence->loadMissing(['boqItem', 'project']);
            $oldStatus = $evidence->status;
            $evidenceLabel = $this->evidenceLabel($evidence);
            $lopId = $managedLop?->getKey() ?? Lop::where('project_id', $evidence->project_id)->value('id_lop');

            $evidence->forceFill([
                'status' => 'approved',
                'review_note' => null,
            ])->save();

            if ($lopId && $evidence->stage === 'pengukuran') {
                $itemKey = LopMeasurementCheck::itemKeyForEvidenceType($evidence->evidence_type);

                if ($itemKey) {
                    LopMeasurementCheck::updateOrCreate(
                        ['lop_id' => $lopId, 'item_key' => $itemKey],
                        ['evidence_id' => $evidence->id_evidence, 'is_not_applicable' => false]
                    );
                }
            }

            ProjectActivityService::log([
                'project_id' => $evidence->project_id,
                'lop_id' => $lopId,
                'evidence_id' => $evidence->id_evidence,
                'activity_type' => 'approve_evidence',
                'title' => 'Eviden Disetujui',
                'description' => 'Admin menyetujui eviden: '.$evidenceLabel,
                'stage' => $evidence->stage,
                'status_before' => $oldStatus,
                'status_after' => 'approved',
                'meta' => [
                    'evidence_type' => $evidence->evidence_type,
                    'boq_item_id' => $evidence->boq_item_id,
                    'boq_designator' => $evidence->boqItem?->designator,
                    'boq_item_name' => $evidence->boqItem?->item_name,
                ],
            ]);

            if ($evidence->uploaded_by) {
                Notification::create([
                    'user_id' => $evidence->uploaded_by,
                    'project_id' => $evidence->project_id,
                    'type' => 'approved',
                    'title' => 'Eviden disetujui',
                    'message' => 'Eviden '.ucfirst($evidence->stage).' Project '.($evidence->project?->project_name ?? '-').' telah disetujui Admin.',
                    'redirect_url' => route('waspang.projects.show', $evidence->project_id),
                ]);
            }

            $project = $this->reconcileProjectStageFromApprovedEvidence((int) $evidence->project_id, $managedLop);
            $project?->setRelation('pt3Preparation', $preparation);

            $flow = $project && $managedLop ? new Pt3MitraEvidenceFlow($project) : null;
            if ($project && (! $flow || ($flow->approvedForFinalization() && $flow->labelingApproved()))) {
                $summary = $project->progressSummary();
                $programSap = strtoupper($project->lop?->program_sap ?? '');
                $isPt2 = str_contains($programSap, 'PT2') || str_contains($programSap, 'PT-2') || str_contains($programSap, 'PT 2');
                $isClosed = in_array($project->lop?->status_progress, ['drop', 'golive'], true)
                    || (bool) $project->lop?->is_golive;
                $alreadyCompleteLogged = ProjectActivityLog::where('project_id', $project->id_project)
                    ->where('activity_type', 'project_completed')
                    ->exists();

                $constructionComplete = $managedLop ? $summary['instalasiDone'] : $summary['finishingDone'];
                if (! $isPt2 && ! $isClosed && $constructionComplete && ! $alreadyCompleteLogged) {
                    ProjectActivityService::log([
                        'project_id' => $project->id_project,
                        'lop_id' => $lopId,
                        'activity_type' => 'project_completed',
                        'title' => 'Project Complete',
                        'description' => 'Seluruh eviden wajib telah disetujui.',
                        'status_after' => 'completed',
                        'meta' => ['progress' => $summary['progress'] ?? null],
                    ]);

                    if ($evidence->uploaded_by) {
                        Notification::create([
                            'user_id' => $evidence->uploaded_by,
                            'project_id' => $evidence->project_id,
                            'type' => 'ready_ut',
                            'title' => 'Project Ready UT',
                            'message' => 'Project "'.($evidence->project?->project_name ?? '-').'" telah selesai dan siap UT.',
                            'redirect_url' => route('waspang.projects.show', $evidence->project_id),
                        ]);
                    }
                }
            }

            return true;
        });
    }

    private function reconcileProjectStageFromApprovedEvidence(int $projectId, ?Lop $managedLop = null): ?Project
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $project = Project::with([
                'evidences',
                'boqItems.designatorData',
                'boqItems.designatorDataByCode',
                'lop.stage',
                'lop.goliveSubmission',
            ])->find($projectId);

            $lop = $managedLop ?? $project?->lop;

            if (! $project || ! $lop) {
                return $project;
            }

            if ($managedLop) {
                $project->setRelation('lop', $managedLop);
                (new Pt3MitraEvidenceFlow($project))->advance((int) auth()->id());
                $managedLop->load('stage');

                return $project;
            }

            $programSap = strtoupper($lop->program_sap ?? '');
            $isPt2 = str_contains($programSap, 'PT2') || str_contains($programSap, 'PT-2') || str_contains($programSap, 'PT 2');
            $stage = $lop->stage;
            $sequence = $stage?->sequence;
            $isClosed = in_array($lop->status_progress, ['drop', 'golive'], true) || (bool) $lop->is_golive;
            $isPausedOrDropped = (bool) ($stage?->is_pause_type || $stage?->is_terminal);

            if ($isPt2 || $isClosed || $isPausedOrDropped || $sequence === null) {
                return $project;
            }

            $summary = $project->progressSummary();
            $nextStage = match (true) {
                $sequence === 6 && ($summary['persiapanDone'] ?? false) => 'instalasi',
                $sequence === 7 && ($summary['instalasiDone'] ?? false) => 'pengukuran',
                $sequence === 8 && ($summary['pengukuranDone'] ?? false) => 'finishing',
                default => null,
            };

            if (! $nextStage) {
                return $project;
            }

            $previousStage = $lop->status_progress;
            $lop->advanceStage($nextStage, auth()->id());

            ProjectActivityService::log([
                'project_id' => $project->id_project,
                'lop_id' => $lop->id_lop,
                'activity_type' => 'lop_stage_advance_reconciled',
                'title' => 'Status LOP Diselaraskan',
                'description' => 'Status LOP diselaraskan setelah seluruh eviden wajib disetujui.',
                'stage' => $nextStage,
                'status_before' => $previousStage,
                'status_after' => $nextStage,
            ]);
        }

        return Project::with(['evidences', 'boqItems.designatorData', 'boqItems.designatorDataByCode', 'lop.stage', 'lop.goliveSubmission'])
            ->find($projectId);
    }

    public function rejectEvidence(Request $request, $id)
    {
        $request->validate([
            'review_note' => 'required|string',
        ]);

        $evidence = Evidence::with(['project', 'boqItem', 'uploader'])->findOrFail($id);

        $oldStatus = $evidence->status;
        $evidenceLabel = $this->evidenceLabel($evidence);

        $evidence->status = 'rejected';
        $evidence->review_note = $request->review_note;
        $evidence->save();

        Notification::create([
            'user_id' => $evidence->uploaded_by,
            'project_id' => $evidence->project_id,
            'type' => 'reject',
            'title' => 'Eviden ditolak Admin',
            'message' => 'Eviden '.$evidence->stage.' ditolak. Note: "'.$request->review_note.'"',
            'redirect_url' => route('waspang.projects.show', $evidence->project_id),
        ]);

        // WEBHOOK EVENT: eviden direject -- event pribadi utk waspang/teknisi pengunggah.
        if ($evidence->uploader) {
            TelegramWebhookEventService::publishToUser(
                $evidence->uploader,
                'evidence_rejected',
                'Eviden Ditolak',
                "Eviden {$evidenceLabel} pada tahap {$evidence->stage} untuk project ".($evidence->project->project_name ?? '-').' ditolak oleh Admin. Catatan: "'.$request->review_note.'"',
                [
                    'evidence_id' => $evidence->id_evidence,
                    'evidence_label' => $evidenceLabel,
                    'stage' => $evidence->stage,
                    'evidence_type' => $evidence->evidence_type,
                    'project_name' => $evidence->project->project_name ?? null,
                    'review_note' => $request->review_note,
                ],
                ['project_id' => $evidence->project_id]
            );
        }

        EvidenceRevisionHistory::create([
            'evidence_id' => $evidence->id_evidence,
            'project_id' => $evidence->project_id,
            'reviewed_by' => auth()->user()->id_user,
            'stage' => $evidence->stage,
            'evidence_type' => $evidence->evidence_type,
            'review_note' => $request->review_note,
            'status' => 'rejected',
        ]);

        ProjectActivityService::log([
            'project_id' => $evidence->project_id,
            'lop_id' => Lop::where('project_id', $evidence->project_id)->value('id_lop'),
            'evidence_id' => $evidence->id_evidence,
            'activity_type' => 'reject_evidence',
            'title' => 'Eviden Ditolak',
            'description' => 'Admin menolak eviden: '.$evidenceLabel.'. Catatan: '.$request->review_note,
            'stage' => $evidence->stage,
            'status_before' => $oldStatus,
            'status_after' => 'rejected',
            'meta' => [
                'review_note' => $request->review_note,
                'evidence_type' => $evidence->evidence_type,
                'boq_item_id' => $evidence->boq_item_id,
                'boq_designator' => $evidence->boqItem?->designator,
                'boq_item_name' => $evidence->boqItem?->item_name,
            ],
        ]);

        return back()->with('success', 'Eviden berhasil direject');
    }

    public function bulkApprove(Request $request)
    {
        $request->validate([
            'evidence_ids' => 'required|array',
            'evidence_ids.*' => 'exists:evidences,id_evidence',
        ]);

        $evidences = Evidence::with(['project', 'boqItem'])
            ->whereIn('id_evidence', $request->evidence_ids)
            ->orderBy('id_evidence')
            ->get();
        $approvedCount = 0;

        foreach ($evidences as $evidence) {
            if ($this->processEvidenceApproval($evidence)) {
                $approvedCount++;
            }
        }

        return back()->with('success', $approvedCount.' Eviden berhasil di-approve sekaligus.');
    }

    public function bulkReviewEvidence(Request $request)
    {
        $request->validate([
            'project_id' => 'required',
            'action' => 'required|in:approve,reject',
        ]);

        if ($request->action === 'approve') {
            Evidence::with(['project', 'boqItem'])
                ->where('project_id', $request->project_id)
                ->where('status', 'pending')
                ->orderBy('id_evidence')
                ->get()
                ->each(fn (Evidence $evidence) => $this->processEvidenceApproval($evidence));
        } else {
            Evidence::where('project_id', $request->project_id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);
        }

        return back()->with('success', 'Bulk review eviden berhasil diproses');
    }

    public function reviewIndex()
    {
        $projects = Project::with([
            'evidences',
            'assignment.waspang',
        ])->get();

        return view('admin.evidences.approval', compact('   '));
    }

    /**
     * Section AP: Step "Persiapan" (baru) di Approval Konstruksi admin --
     * ringkasan 4 sub-step LOP sebelum Persiapan Instalasi (inisiasi/survey/
     * perizinan/material_delivery, sequence 1-5), menyamakan struktur
     * stepper Approval Konstruksi dgn stepper Waspang terbaru (permintaan
     * user). Inisiasi & Survey tidak punya eviden foto yg perlu di-approve
     * di sini (murni indikator posisi LOP) -- Perizinan & Material Delivery
     * PUNYA eviden foto (lihat WaspangController::persiapan()/addPerizinan()/
     * finishMaterialDelivery()), jadi ditampilkan & bisa di-approve/reject
     * lewat partial review-item yg sama dgn step lain (route generik
     * admin.evidences.approve/reject/reset TIDAK dibatasi per-stage, jadi
     * otomatis berfungsi tanpa perubahan backend approve/reject).
     */
    public function reviewPersiapan($id)
    {
        if (auth()->user()->role === 'waspang_tif') {
            return redirect()->route('admin.evidences.review.project', $id);
        }

        $project = Project::with([
            'evidences',
        ])->findOrFail($id);

        $summary = $project->progressSummary();
        $seq = $summary['effectiveStageSequence'] ?? null;
        $stageCode = $summary['effectiveStageCode'] ?? null;
        if ($stageCode === 'drm') {
            $stageCode = 'perizinan';
        }

        // Breakdown 4 sub-step -- status murni dari posisi sequence LOP,
        // persis pola WaspangController::persiapan().
        $subSteps = [
            'inisiasi' => [
                'label' => 'Inisiasi',
                'done' => $seq !== null && $seq > 1,
                'active' => $stageCode === 'inisiasi',
            ],
            'survey' => [
                'label' => 'Survey',
                'done' => $seq !== null && $seq > 2,
                'active' => $stageCode === 'survey',
            ],
            'perizinan' => [
                'label' => 'Perizinan',
                'done' => $seq !== null && $seq > 4,
                'active' => $stageCode === 'perizinan',
            ],
            'material_delivery' => [
                'label' => 'Material Delivery',
                'done' => $seq !== null && $seq > 5,
                'active' => $stageCode === 'material_delivery',
            ],
        ];

        $evidences = $project->evidences ?? collect();

        // Eviden yang BISA di-approve Admin di step ini (stage='perizinan'
        // evidence_type eviden_perizinan/ba_kp, dan stage='material_delivery').
        $perizinanEvidences = $evidences->where('stage', 'perizinan')
            ->where('evidence_type', '!=', 'ba_kp');
        $baKpEvidences = $evidences->where('stage', 'perizinan')
            ->where('evidence_type', 'ba_kp');
        $materialDeliveryEvidences = $evidences->where('stage', 'material_delivery');

        $persiapanDone = $seq !== null && $seq > 5;

        return view('admin.evidences.review-persiapan', compact(
            'project',
            'subSteps',
            'perizinanEvidences',
            'baKpEvidences',
            'materialDeliveryEvidences',
            'persiapanDone'
        ));
    }

    public function reviewProject($id)
    {
        if (auth()->user()->role === 'waspang_tif') {
            return $this->goDeployReview($id, 'preparation');
        }

        $project = Project::with([
            'evidences',
            'boqItems',
        ])->findOrFail($id);

        $barangTiba = $project->evidences
            ->where('stage', 'persiapan')
            ->where('evidence_type', 'barang_tiba');

        $perizinan = $project->evidences
            ->where('stage', 'persiapan')
            ->where('evidence_type', 'perizinan');

        return view('admin.evidences.review-project', compact(
            'project',
            'barangTiba',
            'perizinan'
        ));
    }

    public function resetEvidence($id)
    {
        // 1. Cari eviden berdasarkan ID spesifik yang diklik
        $evidence = Evidence::with(['project', 'boqItem'])->findOrFail($id);

        $oldStatus = $evidence->status;
        $evidenceLabel = $this->evidenceLabel($evidence);

        // 2. UPDATE HANYA PADA 1 ID INI SAJA (Jangan pakai where stage / evidence_type massal)
        $evidence->forceFill([
            'status' => 'pending',
            'review_note' => null,
        ])->save();

        // 3. Catat activity log & notifikasi (opsional, sesuaikan dengan kode Anda)
        $lopId = Lop::where('project_id', $evidence->project_id)->value('id_lop');

        ProjectActivityService::log([
            'project_id' => $evidence->project_id,
            'lop_id' => $lopId,
            'evidence_id' => $evidence->id_evidence,
            'activity_type' => 'reset_evidence',
            'title' => 'Approval Eviden Dibatalkan',
            'description' => 'Admin membatalkan approval pada eviden: '.$evidenceLabel,
            'stage' => $evidence->stage,
            'status_before' => $oldStatus,
            'status_after' => 'pending',
            'meta' => [
                'evidence_type' => $evidence->evidence_type,
                'boq_item_id' => $evidence->boq_item_id,
            ],
        ]);

        Notification::create([
            'user_id' => $evidence->uploaded_by,
            'project_id' => $evidence->project_id,
            'type' => 'reject',
            'title' => 'Approval Dibatalkan',
            'message' => 'Status eviden '.ucfirst($evidence->stage).' diubah kembali menjadi pending oleh Admin.',
            'redirect_url' => route('waspang.projects.show', $evidence->project_id),
        ]);

        return back()->with('success', 'Status eviden berhasil diatur ulang menjadi pending.');
    }

    // STEP 2 - REVIEW INSTALASI
    public function reviewInstalasi($id)
    {
        if (auth()->user()->role === 'waspang_tif') {
            return $this->goDeployReview($id, 'installation');
        }

        $project = Project::with([
            'evidences',
            'assignment.waspang',
            'lop',
        ])->where('id_project', $id)->firstOrFail();

        $materialSource = $project->materialProgressItems();
        $materialBoqItems = $materialSource['items'];

        return view('admin.evidences.review-instalasi', compact('materialBoqItems', 'materialSource', 'project'));
    }

    // STEP 4 - REVIEW PENGUKURAN
    public function reviewPengukuran($id)
    {
        if (auth()->user()->role === 'waspang_tif') {
            $project = $this->goDeployReviewProject((int) $id);
            $project->load(['evidences' => fn ($query) => $query->where('stage', 'pengukuran')
                ->where(fn ($lop) => $lop->where('lop_id', $project->lop->getKey())->orWhereNull('lop_id'))]);
            $stepperStates = $this->goDeployStepperStates($project);
            $measurementChecksByKey = $project->lop->measurementChecks->keyBy('item_key');

            return view('admin.evidences.review-pengukuran', compact('project', 'stepperStates', 'measurementChecksByKey'));
        }

        $project = Project::with([
            'evidences',
            'boqItems',
            'assignment.waspang',
            'lop.stage',
            'lop.measurementChecks',
        ])->findOrFail($id);

        $measurementChecksByKey = $project->lop?->measurementChecks->keyBy('item_key') ?? collect();

        return view('admin.evidences.review-pengukuran', compact('project', 'measurementChecksByKey'));
    }

    // STEP 5 - REVIEW FINISHING
    public function reviewFinishing($id)
    {
        if (auth()->user()->role === 'waspang_tif') {
            return $this->goDeployReview($id, 'labeling');
        }

        $project = Project::with([
            'evidences',
            'assignment.waspang',
            'lop',
        ])->where('id_project', $id)->firstOrFail();

        $materialSource = $project->materialProgressItems();
        $materialBoqItems = $materialSource['items']->filter(function (BoqItem $boq) {
            $designator = $boq->designatorData ?? $boq->designatorDataByCode;

            return (bool) $designator?->requires_finishing_evidence;
        })->values();

        return view('admin.evidences.review-finishing', compact('materialBoqItems', 'materialSource', 'project'));
    }

    private function goDeployReview(int $id, string $step)
    {
        $project = $this->goDeployReviewProject($id);
        $lop = $project->lop;
        $evidenceQuery = $project->evidences()
            ->where(fn ($query) => $query->where('lop_id', $lop->getKey())->orWhereNull('lop_id'));
        if ($step === 'preparation') {
            Pt3InstallationPreparation::constrainReviewEvidence($evidenceQuery->getQuery());
        } else {
            $evidenceQuery->where('stage', match ($step) {
                'installation' => 'instalasi',
                'labeling' => 'finishing',
            });
        }
        $evidences = $evidenceQuery->latest('id_evidence')->get();
        $materialSource = $step !== 'preparation' ? $project->materialProgressItems() : null;
        $stepperStates = $this->goDeployStepperStates($project);
        $savedLabeling = $step === 'labeling'
            ? (new Pt3FinishingLabeling($project->getRelation('pt3Preparation')->labeling_item_ids, $evidences))->reviewSelection()
            : null;

        return view('admin.evidences.go-deploy.index', compact('project', 'step', 'evidences', 'materialSource', 'stepperStates', 'savedLabeling'));
    }

    private function goDeployReviewProject(int $id): Project
    {
        $preparation = Pt3Preparation::forDistrict(auth()->user())
            ->where('project_id', $id)->where('review_status', 'assigned')
            ->firstOrFail();
        $project = Project::with('assignment.waspang')->findOrFail($id);
        abort_if($project->lops()->whereKeyNot($preparation->lop_id)->exists(), 409,
            'Pilih LOP yang tepat untuk membuka review pada project dengan beberapa LOP.');
        $lop = $project->lops()->findOrFail($preparation->lop_id);
        if (LopClosingWorkflow::isGolive($lop) && app(DatabaseSchemaInspector::class)->hasTable('lop_closings')) {
            $lop->load('closing');
        }

        return $project->setRelation('lop', $lop)->setRelation('pt3Preparation', $preparation);
    }

    private function goDeployStepperStates(Project $project): array
    {
        $lop = $project->lop;
        $evidences = $project->evidences()
            ->where(fn ($query) => $query->where('lop_id', $lop->getKey())->orWhereNull('lop_id'))
            ->whereIn('stage', ['persiapan', 'persiapan_instalasi', 'material_delivery', 'instalasi', 'pengukuran', 'finishing'])
            ->toBase()->distinct()->get(['stage', 'evidence_type', 'status', 'boq_item_id']);

        return Pt3ExecutionReview::stepperStates(
            $evidences,
            $lop->status_progress,
            $lop->is_golive || $lop->status_progress === 'golive',
            $project->getRelation('pt3Preparation')->labeling_item_ids,
        );
    }

    // STEP 6 - REVIEW / UPLOAD DOKUMEN FI-OGP GOLIVE (Section AF)
    public function reviewGolive($id)
    {
        if (auth()->user()->role === 'waspang_tif') {
            $project = $this->goDeployReviewProject((int) $id);
            $project->lop->load(['goliveSubmission', 'goliveVerification']);
            $stepperStates = $this->goDeployStepperStates($project);

            return view('admin.evidences.review-golive', compact('project', 'stepperStates'));
        }

        $project = Project::with([
            'lop.goliveSubmission',
            'lop.goliveVerification',
            'assignment.waspang',
        ])->where('id_project', $id)->firstOrFail();

        return view('admin.evidences.review-golive', compact('project'));
    }

    // Upload parsial FI-OGP disimpan sebagai draft. Selama draft, Admin
    // masih boleh menambah dan menghapus file. Draft tidak mengubah stage
    // LOP dan belum muncul sebagai antrean verifikasi SDI.
    public function saveGoliveDraft(Request $request, $id)
    {
        $project = Project::with(['lop.stage', 'lop.goliveSubmission'])->where('id_project', $id)->firstOrFail();
        $lop = $project->lop;

        if (! $lop) {
            return back()->with('error', 'LOP untuk project ini belum ada.');
        }

        if ($lop->goliveSubmission?->isLocked()) {
            return back()->with('error', 'Dokumen sudah disubmit dan dikunci. Upload ulang tidak diperbolehkan.');
        }

        $request->validate([
            'capture_valins' => 'nullable|array',
            'capture_valins.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            'abd_valid4' => 'nullable|array',
            'abd_valid4.*' => 'file|mimes:pdf|max:10240',
            'kml' => 'nullable|array',
            'kml.*' => 'file|mimes:kml,xml|max:5120',
            'mancore_input_type' => 'nullable|in:photo,excel',
            'mancore' => 'nullable|array',
            'mancore.*' => 'file|mimes:jpeg,png,jpg,webp,xls,xlsx|max:10240',
        ]);

        $submission = $lop->goliveSubmission
            ?? new LopGoliveSubmission(['lop_id' => $lop->id_lop]);
        $submission->lop_id = $lop->id_lop;

        $folder = 'evidences/golive/'.$lop->id_lop;
        $uploadedCategories = [];

        // Revisi (permintaan user): tiap kategori sekarang boleh MULTIPLE
        // file -- file baru DITAMBAHKAN ke daftar yg sudah ada (bukan
        // menimpa), supaya upload boleh dilakukan bertahap/berkali-kali
        // tanpa menghilangkan file yg sudah tersimpan. Kolom *_path lama
        // ikut disinkron ke file TERAKHIR (kompatibilitas mundur, dibaca
        // di tempat lain yg belum diupdate ke *_paths).
        $appendFiles = function (string $key, string $prefix) use ($request, $folder, $submission, &$uploadedCategories): void {
            if (! $request->hasFile($key)) {
                return;
            }

            $existing = $submission->filesFor($key);

            foreach ((array) $request->file($key) as $file) {
                if (! $file) {
                    continue;
                }

                $filename = $prefix.'_'.time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
                $existing[] = $file->storeAs($folder, $filename, 'public');
            }

            $submission->{$key.'_paths'} = $existing;
            $submission->{$key.'_path'} = end($existing) ?: null;
            $uploadedCategories[] = $key;
        };

        $appendFiles('capture_valins', 'capture_valins');
        $appendFiles('abd_valid4', 'abd_valid4');
        $appendFiles('kml', 'kml');
        $appendFiles('mancore', 'mancore');

        if ($request->filled('mancore_input_type')) {
            $submission->mancore_input_type = $request->input('mancore_input_type');
        }

        // Revisi (permintaan user): "Tanggal FI" = momen admin SELESAI
        // upload ke-4 kategori dokumen (isComplete() PERTAMA KALI true).
        // Sengaja TIDAK ditimpa lagi kalau admin upload/hapus file lagi
        // setelahnya -- ini histori, bukan status live.
        if ($submission->isComplete() && ! $submission->fi_completed_at) {
            $submission->fi_completed_at = now();
        }

        $submission->submission_status = LopGoliveSubmission::STATUS_DRAFT;
        $submission->draft_saved_by = auth()->id();
        $submission->draft_saved_at = now();
        $submission->save();

        if (count($uploadedCategories) > 0) {
            ProjectActivityService::log([
                'project_id' => $project->id_project,
                'lop_id' => $lop->id_lop,
                'activity_type' => 'golive_submission_draft_upload',
                'title' => 'Draft Dokumen FI-OGP Golive Diunggah',
                'description' => 'Admin mengunggah '.count($uploadedCategories).' kategori dokumen FI-OGP Golive untuk LOP: '.$lop->lop_name,
                'stage' => 'fi_ogp_golive',
                'status_after' => $submission->isComplete() ? 'draft_complete' : 'draft_partial',
                'meta' => ['uploaded_categories' => array_values(array_unique($uploadedCategories))],
            ]);
        }

        return back()->with('success', $submission->isComplete()
            ? 'Draft tersimpan. Empat syarat sudah lengkap dan siap disubmit.'
            : 'Draft dokumen FI-OGP Golive berhasil disimpan.');
    }

    // Final submit hanya mengubah status draft menjadi submitted. Setelah
    // titik ini dokumen dikunci dan LOP masuk antrean verifikasi SDI.
    public function submitGoliveDocuments(Request $request, $id)
    {
        $project = Project::with(['lop.stage', 'lop.goliveSubmission'])->where('id_project', $id)->firstOrFail();
        $lop = $project->lop;
        $submission = $lop?->goliveSubmission;

        if (! $lop || ! $submission) {
            return back()->with('error', 'Draft dokumen FI-OGP Golive belum tersedia.');
        }

        if ($submission->isSubmitted()) {
            return back()->with('error', 'Dokumen sudah disubmit dan sedang menunggu verifikasi SDI.');
        }

        if (! $submission->isComplete()) {
            return back()->with('error', 'Submit belum tersedia. Lengkapi Capture Valins, PDF ABD & Valid4, File KML, dan Mancore.');
        }

        // Self-heal untuk data yang pernah di-approve lewat jalur bulk lama:
        // sinkronkan urutan tahap berdasarkan kondisi eviden aktual sebelum
        // memeriksa gate FI-OGP. Tidak melompati tahap yang syaratnya belum
        // benar-benar terpenuhi.
        $project = $this->reconcileProjectStageFromApprovedEvidence((int) $project->id_project) ?? $project;
        $lop = $project->lop;
        $submission = $lop?->goliveSubmission;

        /*
        |--------------------------------------------------------------------------
        | AUTO-ADVANCE status_progress: finishing (9) -> fi_ogp_golive (10)
        |--------------------------------------------------------------------------
        | Barier & gate PERSIS SAMA dgn approveEvidence()/toggleMeasurementCheck():
        | bukan PT2, belum drop/golive, tidak sedang hold/drop, persis di
        | sequence 9 (Finishing), DAN finishingDone (seluruh eviden wajib s.d.
        | Finishing sudah disetujui). Baru maju kalau ke-4 dokumen submission
        | ini JUGA lengkap.
        */
        $programSap = strtoupper($lop->program_sap ?? '');
        $isPt2 = str_contains($programSap, 'PT2') || str_contains($programSap, 'PT-2') || str_contains($programSap, 'PT 2');
        $isAlreadyClosed = in_array($lop->status_progress, ['drop', 'golive'], true) || (bool) $lop->is_golive;

        $summary = $project->progressSummary();
        $currentStage = $lop->stage;
        $currentSequence = $currentStage?->sequence;
        $isPausedOrDropped = (bool) ($currentStage?->is_pause_type || $currentStage?->is_terminal);

        if ($isPt2 || $isAlreadyClosed || $currentSequence === null || $isPausedOrDropped) {
            return back()->with('error', 'LOP tidak dapat disubmit pada status saat ini.');
        }

        $preparation = app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations')
            ? Pt3Preparation::where('lop_id', $lop->getKey())->where('project_id', $project->getKey())->first()
            : null;
        $project->setRelation('pt3Preparation', $preparation);
        $flow = $preparation ? new Pt3MitraEvidenceFlow($project) : null;
        $goDeployApprovalsComplete = ! $flow || $flow->approvedForFinalization();
        $labelingApproved = ! $flow || $flow->labelingApproved();
        $finishingComplete = $flow ? $summary['instalasiDone'] && $labelingApproved : $summary['finishingDone'];

        if (! $finishingComplete || $currentSequence !== 9 || ! $goDeployApprovalsComplete) {
            $blockers = collect();

            if (! $goDeployApprovalsComplete) {
                $blockers->push('approval eviden Persiapan Instalasi, slot per unit Instalasi, atau Pengukuran belum lengkap');
            }

            if (! ($summary['instalasiDone'] ?? false)) {
                $blockers->push('approval eviden Instalasi belum lengkap');
            }

            if (! ($summary['pengukuranDone'] ?? false)) {
                $blockers->push('approval lima item Pengukuran belum lengkap');
            }

            if (! $labelingApproved) {
                $blockers->push('pilihan atau persetujuan foto Pelabelan belum lengkap');
            } elseif (! $flow && ($summary['finishingApproved'] ?? 0) < ($summary['finishingTotal'] ?? 0)) {
                $blockers->push('approval eviden Final Finishing belum lengkap');
            }

            if ($currentSequence !== 9) {
                $blockers->push('status LOP masih berada di '.($currentStage?->label ?? $lop?->status_progress ?? 'tahap yang tidak dikenali'));
            }

            return back()->with(
                'error',
                'Submit FI-OGP belum dapat dilakukan: '.$blockers->unique()->implode('; ').'.'
            );
        }

        $submission = DB::transaction(function () use ($lop, $project, $submission, $preparation): ?LopGoliveSubmission {
            if ($preparation) {
                $locked = Pt3Preparation::whereKey($preparation->getKey())->lockForUpdate()->firstOrFail();
                $lop = $locked->lop()->lockForUpdate()->firstOrFail();
                $submission = $lop->goliveSubmission()->lockForUpdate()->first();
                $project->setRelation('pt3Preparation', $locked)->setRelation('lop', $lop)->load('evidences');
                $flow = new Pt3MitraEvidenceFlow($project);
                if ($locked->review_status !== 'assigned' || $lop->status_progress !== 'finishing' || $lop->is_golive
                    || ! $submission || $submission->isSubmitted() || ! $submission->isComplete()
                    || ! $flow->approvedForFinalization() || ! $flow->labelingApproved()) {
                    return null;
                }
            }

            $submission->submission_status = LopGoliveSubmission::STATUS_SUBMITTED;
            $submission->submitted_by = auth()->id();
            $submission->submitted_at = now();
            $submission->save();

            $lop->advanceStage('fi_ogp_golive', auth()->id());

            ProjectActivityService::log([
                'project_id' => $project->id_project,
                'lop_id' => $lop->id_lop,
                'activity_type' => 'golive_submission_submitted',
                'title' => 'Dokumen FI-OGP Golive Disubmit',
                'description' => 'Empat syarat FI-OGP Golive dikunci dan dikirim untuk verifikasi SDI.',
                'stage' => 'fi_ogp_golive',
                'status_before' => 'finishing',
                'status_after' => 'fi_ogp_golive',
            ]);

            ProjectActivityService::log([
                'project_id' => $project->id_project,
                'lop_id' => $lop->id_lop,
                'activity_type' => 'lop_stage_advance',
                'title' => 'LOP Maju ke FI-OGP Golive',
                'description' => 'Dokumen FI-OGP Golive telah disubmit, LOP maju ke tahap FI-OGP Golive.',
                'stage' => 'fi_ogp_golive',
                'status_before' => 'finishing',
                'status_after' => 'fi_ogp_golive',
            ]);

            return $submission;
        });
        if (! $submission) {
            return back()->with('error', 'Status LOP atau syarat FI-OGP berubah. Muat ulang halaman sebelum submit.');
        }

        TelegramWebhookEventService::publishSdiVerificationRequested(
            'PT3',
            (int) $project->id_project,
            (int) $lop->id_lop,
            (string) $project->project_name,
            $lop->lop_name,
            auth()->user(),
            [
                'pid' => $project->pid,
                'submitted_at' => optional($submission->submitted_at)->toIso8601String(),
            ],
        );

        return back()->with('success', 'Dokumen berhasil disubmit, dikunci, dan sekarang menunggu verifikasi SDI.');
    }

    // Revisi (permintaan user): hapus 1 file yg sudah tersimpan dari salah
    // satu kategori dokumen FI-OGP Golive (sekarang multi-file per
    // kategori) -- file fisik ikut dihapus dari storage. Kolom *_path
    // lama disinkron ulang ke file TERAKHIR yg tersisa (atau null kalau
    // kategori itu jadi kosong).
    public function removeGoliveDocument(Request $request, $id)
    {
        $request->validate([
            'key' => 'required|in:capture_valins,abd_valid4,kml,mancore',
            'path' => 'required|string',
        ]);

        $project = Project::with(['lop.goliveSubmission'])->where('id_project', $id)->firstOrFail();
        $lop = $project->lop;
        $submission = $lop?->goliveSubmission;

        if (! $submission) {
            return back()->with('error', 'Belum ada dokumen FI-OGP Golive untuk LOP ini.');
        }

        if ($submission->isLocked()) {
            return back()->with('error', 'Dokumen sudah disubmit dan dikunci. File tidak dapat dihapus.');
        }

        $key = $request->input('key');
        $path = $request->input('path');
        $existing = $submission->filesFor($key);

        if (! in_array($path, $existing, true)) {
            return back()->with('error', 'File tidak ditemukan atau sudah dihapus sebelumnya.');
        }

        $existing = array_values(array_filter($existing, fn ($p) => $p !== $path));
        $submission->{$key.'_paths'} = $existing;
        $submission->{$key.'_path'} = end($existing) ?: null;
        $submission->draft_saved_by = auth()->id();
        $submission->draft_saved_at = now();
        $submission->save();

        Storage::disk('public')->delete($path);

        ProjectActivityService::log([
            'project_id' => $project->id_project,
            'lop_id' => $lop->id_lop,
            'activity_type' => 'golive_submission_delete',
            'title' => 'File Dokumen FI-OGP Golive Dihapus',
            'description' => 'Admin menghapus 1 file kategori '.$key.' pada dokumen FI-OGP Golive LOP: '.$lop->lop_name,
            'stage' => 'fi_ogp_golive',
        ]);

        return back()->with('success', 'File berhasil dihapus.');
    }

    public function reviewBoq($id)
    {
        // Ambil project lengkap dengan relasi LOP dan item BOQ beserta data master designator-nya
        $project = Project::with([
            'lop',
            'boqItems' => function ($query) {
                $query->with('designatorData');
            },
        ])->findOrFail($id);

        // Ambil peta harga designator (harga terbaru) untuk Package LOP ini,
        // dipakai untuk menghitung Nilai Material & Nilai Jasa berdasarkan Qty Actual.
        $packageId = $project->lop?->package_id;
        $priceMap = collect();

        if ($packageId) {
            $latestPriceIds = DB::table('designator_package_prices')
                ->selectRaw('MAX(id_price) AS id_price')
                ->where('package_id', $packageId)
                ->groupBy('designator_id');

            $priceMap = DB::table('designator_package_prices as dpp')
                ->joinSub($latestPriceIds, 'latest_price', function ($join) {
                    $join->on('latest_price.id_price', '=', 'dpp.id_price');
                })
                ->selectRaw("dpp.designator_id, CAST(NULLIF(TRIM(dpp.price), '') AS DECIMAL(20,2)) AS price")
                ->get()
                ->pluck('price', 'designator_id');
        }

        // Lempar data ke file review-boq yang baru saja dibuat
        return view('admin.evidences.review-boq', compact('project', 'priceMap'));
    }

    public function downloadPreview($id)
    {
        $project = Project::with([
            'lop',
            'evidences' => function ($q) {
                $q->where('status', 'approved'); // Hanya ambil berkas yang lolos verifikasi
            },
        ])->findOrFail($id);

        return view('admin.evidences.download-preview', compact('project'));
    }

    public function downloadZip(Request $request, $id)
    {
        $onlyStage = $request->query('only_stage'); // Ambil info parameter pemicu unduhan step

        // Section AR: only_stage sekarang boleh berupa daftar dipisah koma
        // (mis. 'perizinan,material_delivery' utk tombol Step 1 Persiapan
        // yg baru, Section AP) -- 1 nilai tunggal tetap jalan persis seperti
        // sebelumnya (whereIn dgn 1 elemen setara where biasa).
        $onlyStages = $onlyStage
            ? array_values(array_filter(array_map('trim', explode(',', $onlyStage))))
            : [];

        $project = Project::with(['evidences' => function ($q) use ($onlyStages) {
            $q->where('status', 'approved')
                ->select(['id_evidence', 'project_id', 'boq_item_id', 'stage', 'evidence_type', 'file_path'])
                ->when(! empty($onlyStages), function ($sub) use ($onlyStages) {
                    $sub->whereIn('stage', $onlyStages); // Filter stage jika diklik tombol per-step
                });
        }, 'evidences.boqItem:id_boq,designator'])->findOrFail($id);

        $evidences = $project->evidences;

        if ($evidences->isEmpty()) {
            return back()->with('error', 'Tidak ada data foto yang disetujui untuk diunduh.');
        }

        // Nama file dinamis
        $suffix = $onlyStage ? '_'.ucfirst(str_replace(',', '-', $onlyStage)) : '_Semua_Eviden';
        $zipFileName = 'Eviden'.$suffix.'_'.Str::slug($project->project_name).'.zip';
        $zipPath = tempnam(sys_get_temp_dir(), 'dompis-eviden-');

        if ($zipPath === false) {
            return back()->with('error', 'Gagal membuat file arsip kompresi.');
        }

        $zip = new ZipArchive;
        $ready = false;

        try {
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                foreach ($evidences as $evidence) {
                    $filePath = public_path('storage/'.$evidence->file_path);
                    if (! is_file($filePath)) {
                        continue;
                    }

                    $designatorCode = $evidence->boqItem ? '_'.Str::slug($evidence->boqItem->designator) : '';
                    $folder = $evidence->stage.'/'.$evidence->evidence_type.'/';
                    $extension = pathinfo($filePath, PATHINFO_EXTENSION);
                    $name = $folder.now()->format('Ymd').$designatorCode.'_'.uniqid().'.'.$extension;

                    $zip->addFile($filePath, $name);
                }
                $hasFiles = $zip->numFiles > 0;
                $ready = $zip->close() && $hasFiles;
            }
        } finally {
            if (! $ready && is_file($zipPath)) {
                unlink($zipPath);
            }
        }

        if (! $ready) {
            return back()->with('error', 'Gagal membuat file arsip kompresi.');
        }

        return response()->download($zipPath, $zipFileName)->deleteFileAfterSend(true);
    }

    public function boqDesignators(Request $request)
    {
        $request->validate(['customer_id' => 'sometimes|required|integer|min:1']);
        $customerId = $request->integer('customer_id');
        $columns = ['id_designator', 'designator', 'item_name', 'unit'];
        if ($customerId) {
            $columns[] = 'type';
        }

        return response()->json(Designator::query()
            ->forCustomer($customerId ?: ($request->boolean('default_customer') ? Customer::defaultId() : null))
            ->orderBy('designator')
            ->toBase()
            ->get($columns));
    }

    public function storeBoq(Request $request)
    {
        $request->validate([
            'project_id' => 'required|exists:projects,id_project',
            'designator_id' => 'required|array',
            'boq_qty' => 'required|array',
        ]);

        $project = Project::findOrFail($request->project_id);

        // Ambil LOP otomatis (1 Project = 1 LOP)
        $lop = $project->lop;

        if (! $lop) {
            return back()
                ->with('error', 'LOP untuk project ini belum tersedia.')
                ->with('reopen_lop', $request->input('reopen_lop'));
        }

        foreach ($request->designator_id as $index => $designatorId) {

            if (! $designatorId) {
                continue;
            }

            $designator = Designator::forCustomer($project->customer_id)
                ->where('id_designator', $designatorId)
                ->first();

            if (! $designator) {
                continue;
            }

            // Cek duplicate
            $exists = BoqItem::where('lop_id', $lop->id_lop)
                ->where('designator_id', $designator->id_designator)
                ->exists();

            if ($exists) {
                continue;
            }

            BoqItem::create([
                'project_id' => $project->id_project,
                'lop_id' => $lop->id_lop,

                'designator_id' => $designator->id_designator,
                'designator' => $designator->designator,
                'item_name' => $designator->item_name,
                'unit' => $designator->unit,

                'quantity_plan' => $request->boq_qty[$index] ?? 0,
                'quantity_actual' => 0,
            ]);
        }

        return back()
            ->with('success', 'Item BOQ berhasil ditambahkan.')
            ->with('reopen_lop', $request->input('reopen_lop'));
    }

    // RELASI DENGAN LOP
    public function lops()
    {
        return $this->hasMany(Lop::class, 'project_id', 'id_project');
    }

    // UPLOAD FILE KML
    public function uploadKml(Request $request, $id, ?int $lopId = null)
    {
        if ($lopId === null) {
            $this->ensureLegacyAssignment($id);
        }

        $request->validate([
            'kml_file' => 'required|file|mimes:kml,xml|max:5120',
        ]);

        $replaced = app(ProjectKml::class)->upload($id, $lopId, $request->file('kml_file'));

        return back()->with('success', $replaced
            ? 'Desain aktif diganti dengan KML terbaru. Versi sebelumnya tersimpan di riwayat.'
            : 'File KML berhasil diunggah sebagai desain aktif.');
    }

    private function ensureLegacyAssignment($projectId): void
    {
        if (auth()->user()?->location_scope !== null) {
            $eligibleLops = Lop::where('project_id', $projectId);
            abort_unless((clone $eligibleLops)->exists(), 404);
            abort_if(Lop::withoutGlobalScope(\App\Models\Scopes\OperationalLocationScope::class)
                ->where('project_id', $projectId)
                ->whereNotIn('id_lop', $eligibleLops->select('id_lop'))->exists(), 403,
                'Aksi tingkat project memerlukan cakupan untuk seluruh LOP di project ini.');
        }

        if (app(\App\Services\DatabaseSchemaInspector::class)->hasTable('pt3_preparations')) {
            abort_if(\App\Models\Pt3Preparation::where('project_id', $projectId)->exists(), 403,
                'Assignment LOP ini dilakukan melalui verifikasi Go Deploy.');
        }
    }

    public function viewKml($id)
    {
        $project = Project::where('id_project', $id)->firstOrFail();

        if (! $project->kml_file) {
            return back()->withErrors('File KML belum tersedia.');
        }

        $kmlUrl = asset('storage/'.$project->kml_file);

        return view('admin.projects.kml-map', compact('project', 'kmlUrl'));
    }

    // private function defaultCustomerId(): ?int
    // {
    //     return DB::table('customers')
    //         ->where('customer_code', 'TIF')
    //         ->value('id_customer');
    // }

    private function evidenceLabel($evidence)
    {
        $typeLabels = [
            'barang_tiba' => 'Barang Tiba',
            'perizinan' => 'Perizinan',
            'progress_boq' => 'Progress BOQ',
            'otdr' => 'OTDR',
            'opm' => 'OPM',
            'kedalaman' => 'Kedalaman Galian',
            'finishing' => 'Finishing',
        ];

        $stageLabel = ucfirst($evidence->stage ?? '-');
        $typeLabel = $typeLabels[$evidence->evidence_type] ?? ucfirst(str_replace('_', ' ', $evidence->evidence_type));

        if ($evidence->boqItem) {
            return $stageLabel.' | '.
                $typeLabel.' | '.
                ($evidence->boqItem->designator ?? '-').' - '.
                ($evidence->boqItem->item_name ?? '-');
        }

        return $stageLabel.' | '.$typeLabel;
    }
}
