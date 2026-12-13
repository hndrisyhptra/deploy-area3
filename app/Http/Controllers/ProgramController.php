<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\Pt2Lop;
use App\Models\Pt2Project;
use App\Models\Pt3Preparation;
use App\Models\Lop;
use App\Models\User;
use App\Models\Designator; // <-- TAMBAHKAN MODEL INI
use App\Models\BoqItem;
use App\Services\AdminTifAreaScope;
use App\Services\DatabaseSchemaInspector;
use App\Services\ProjectDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProgramController extends Controller
{
    /**
     * Daftar Region -> Branch, dipakai untuk filter Region di halaman Project
     * ID (menu baru role TIF/PM) -- disamakan persis dengan daftar yang
     * dipakai di ImportController::pidRegions() dan DashboardController
     * supaya konsisten di seluruh aplikasi.
     */
    private function pidRegions(): array
    {
        return ProjectDashboard::REGIONS;
    }

    /**
     * Opsi status mengikuti master status_progress LOP.
     */
    private function statusProgressOptions($stages = null): array
    {
        $stages ??= ProjectStage::query()
            ->orderByRaw('sequence IS NULL, sequence ASC')
            ->orderBy('label')
            ->get();

        return $stages->filter(fn ($stage) => (bool) $stage->is_active)
            ->pluck('label', 'code')->all();
    }

    /**
     * Role TIF & PM memakai tampilan Project ID yang berbeda dari Admin --
     * cuma "Detail Project" (modal) & "Tracking Progress", tanpa aksi
     * manajemen (Assign/Edit/Delete/Upload KML) yang memang bukan wewenang
     * kedua role ini. Makanya view-nya diarahkan ke folder pm.program.*,
     * BUKAN admin.program.* (lihat resources/views/pm/program/*.blade.php).
     */
    private function viewForRole(string $slug): string
    {
        $role = auth()->user()?->role;

        return in_array($role, ['tif', 'pm'], true)
            ? "pm.program.{$slug}"
            : "admin.program.{$slug}";
    }

    /**
     * Engine Utama Pencarian & Pagination untuk Semua Program (Selain PT 2)
     */
    private function getProgramData(Request $request, $programName)
    {
        $search = $request->input('search');
        $branch = $request->input('branch');
        $region = $request->input('region');
        $statusProgress = $request->input('status_progress', $request->input('status_project'));
        $regions = $this->pidRegions();

        $canManage = ! in_array(auth()->user()?->role, ['tif', 'pm'], true);
        $relations = ['lops', 'boqItems', 'assignment.waspang', 'assignment.teknisi'];
        if (auth()->user()?->role === 'tif') {
            $relations[] = 'boqItems.designatorData';
            $relations[] = 'lops.surveyRounds.items';
        }

        $allPt3 = $programName === 'PT 3';
        $programs = $allPt3 ? Project::PT3_INTERNAL_PROGRAMS : [$programName];
        $query = Project::with($relations)
            ->whereIn('program', $programs)
            ->when($allPt3, fn ($query) => $query->where(fn ($query) => $query->where('customer_id', 1)->orWhereNull('customer_id')));

        $lopId = $allPt3 ? $request->integer('lop_id') : 0;
        if ($lopId > 0) {
            $query->whereHas('lops', fn ($lops) => $lops->whereKey($lopId));
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                  ->orWhere('pid', 'like', "%{$search}%")
                  ->orWhere('pid_sap', 'like', "%{$search}%")
                  ->orWhere('mitra_name', 'like', "%{$search}%")
                  ->orWhereHas('lop', function ($qLop) use ($search) {
                      $qLop->where('sto', 'like', "%{$search}%")
                           ->orWhere('branch', 'like', "%{$search}%")
                           ->orWhere('id_ihld', 'like', "%{$search}%")
                           ->orWhere('lop_name', 'like', "%{$search}%");
                  });
            });
        }

        // Region: batasi ke branch-branch yang termasuk region tsb. Kalau
        // branch spesifik JUGA dipilih, filter branch di bawah yang menang
        // (persis pola updateBranchDropdown() di Data BOQ).
        if ($region) {
            $regionKey = strtoupper(trim((string) $region));

            if (isset($regions[$regionKey])) {
                $query->whereHas('lop', function ($qLop) use ($regions, $regionKey) {
                    $qLop->whereIn(DB::raw('UPPER(TRIM(branch))'), $regions[$regionKey]);
                });
            }
        }

        if ($branch) {
            $query->whereHas('lop', function ($qLop) use ($branch) {
                $qLop->where('branch', $branch);
            });
        }

        if ($statusProgress) {
            $query->whereHas('lops', function ($lopQuery) use ($statusProgress) {
                $lopQuery->where('status_progress', $statusProgress);
            });
        }

        $perPage = (int) $request->input('per_page', 10);
        $perPage = in_array($perPage, [10, 20, 50, 100], true) ? $perPage : 10;
        $projects = $query->latest('updated_at')->paginate($perPage)->withQueryString();
        $projects->getCollection()->each(function (Project $project) use ($lopId): void {
            // `lop` adalah kompatibilitas 1-to-1 lama. Gunakan hasil relasi
            // `lops` yang sudah dimuat agar tidak menjalankan query kedua.
            $project->setRelation('lop', $lopId > 0 ? $project->lops->find($lopId) : $project->lops->first());
        });

        $stages = ProjectStage::query()
            ->orderByRaw('sequence IS NULL, sequence ASC')
            ->orderBy('label')
            ->get();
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

            // Kode legacy yang tidak ada di master tetap memakai engine lama.
            // Pada data normal seluruh ringkasan ini murni in-memory.
            if ($lop && ! $stage) {
                return [$project->id_project => $project->progressSummary()];
            }

            $sequence = $effectiveStage?->sequence;
            $progress = $sequence !== null
                ? (int) round((($sequence - 1) / 10) * 100)
                : 0;

            return [$project->id_project => [
                'progress' => $progress,
                'stageLabel' => $effectiveStage?->label ?? 'Persiapan',
                'effectiveStageLabel' => $effectiveStage?->label ?? 'Persiapan',
                'effectiveStageColor' => $effectiveStage?->color,
                'effectiveStageCode' => $effectiveStage?->code,
                'isHold' => (bool) ($stage?->is_pause_type),
                'isDrop' => (bool) ($stage?->is_terminal),
            ]];
        });

        // Ambil unique branch khusus untuk dropdown filter program ini
        $branches = Lop::whereHas('project', function ($query) use ($programs, $allPt3) {
                $query->whereIn('program', $programs)
                    ->when($allPt3, fn ($query) => $query->where(fn ($query) => $query->where('customer_id', 1)->orWhereNull('customer_id')));
            })
            ->whereNotNull('branch')
            ->where('branch', '!=', '')
            ->distinct()
            ->orderBy('branch')
            ->pluck('branch');

        // PM/TIF memakai halaman read-only dan tidak merender modal assign/BOQ.
        // Hindari memuat seluruh master user + designator pada setiap halaman
        // mereka karena datanya tidak pernah dipakai oleh view tersebut.
        $assignableUsers = $canManage
            ? User::roleCode(['teknisi', 'waspang'])->with('roleRef')->get(['id_user', 'name', 'role_id', 'mitra_name'])
            : collect();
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
        $designators = $canManage
            ? Designator::orderBy('designator', 'asc')
                ->get(['id_designator', 'designator', 'item_name', 'unit'])
            : collect();

        $preparationLopIds = $allPt3 && $canManage && $projects->isNotEmpty()
            && app(\App\Services\DatabaseSchemaInspector::class)->hasTable('pt3_preparations')
            ? Pt3Preparation::whereIn('project_id', $projects->getCollection()->modelKeys())->pluck('lop_id', 'project_id')
            : collect();

        return [
            'projects' => $projects,
            'branches' => $branches,
            'assignableUsers' => $assignableUsers,
            'assignmentCounts' => $assignmentCounts,
            'designators' => $designators, // <-- KIRIM VARIABELNYA KE BLADE
            'progressSummaries' => $progressSummaries,
            'regions' => $regions,
            'statusOptions' => $this->statusProgressOptions($stages),
            'programName' => $programName,
            'preparationLopIds' => $preparationLopIds,
        ];
    }

    public function pt3(Request $request)
    {
        if ($request->user()->role === 'admin_tif') {
            return $this->pt3ForAdminTif($request);
        }

        return view($this->viewForRole('osp'), $this->getProgramData($request, 'PT 3') + [
            'programRoute' => 'program.pt3',
        ]);
    }

    private function pt3ForAdminTif(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'status_progress' => 'nullable|string|max:50',
            'lop_id' => 'nullable|integer|min:1',
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status_progress'] ?? '';
        $lopId = $filters['lop_id'] ?? null;
        $modal = $request->boolean('modal');
        $hasPreparation = app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations');

        $lops = Lop::query()
            ->select('id_lop', 'project_id', 'id_ihld', 'lop_name', 'branch', 'sto', 'status_progress', 'package_id')
            ->tap(fn ($query) => app(AdminTifAreaScope::class)->apply($query, $request->user()))
            ->with('project:id_project,project_name,program,kml_file')
            ->whereHas('project', fn ($project) => $project->whereIn('program', Project::PT3_INTERNAL_PROGRAMS)
                ->where(fn ($customer) => $customer->where('customer_id', 1)->orWhereNull('customer_id')))
            ->when($hasPreparation, fn ($query) => $query->with(['preparation' => fn ($prep) => $prep
                ->select('id', 'lop_id', 'review_status')
                ->withCount(['documents as document_categories_count' => fn ($docs) => $docs->select(DB::raw('COUNT(DISTINCT category)'))])]))
            ->selectRaw('CASE WHEN '.Lop::boqPlanReadySql().' THEN 1 ELSE 0 END AS boq_plan_ready')
            ->when($lopId, fn ($query) => $query->whereKey($lopId))
            ->when($status !== '', fn ($query) => $query->where('status_progress', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->where('id_ihld', 'like', "%{$search}%")
                ->orWhere('lop_name', 'like', "%{$search}%")
                ->orWhere('branch', 'like', "%{$search}%")
                ->orWhere('sto', 'like', "%{$search}%")
                ->orWhereHas('project', fn ($project) => $project->where('project_name', 'like', "%{$search}%"))))
            ->orderByDesc('id_lop')
            ->simplePaginate(20)
            ->withQueryString();

        $selectedLop = $lopId ? $lops->getCollection()->find($lopId) : null;
        $legacyBoq = null;
        if ($selectedLop && (! $hasPreparation || ! $selectedLop->preparation)) {
            $selectedLop->load('package:id_package,package_name');
            $singleLop = ! Lop::where('project_id', $selectedLop->project_id)
                ->whereKeyNot($selectedLop->getKey())->exists();
            $legacyBoq = BoqItem::where('project_id', $selectedLop->project_id)
                ->where(fn ($items) => $items->where('lop_id', $selectedLop->getKey())
                    ->when($singleLop, fn ($items) => $items->orWhereNull('lop_id')))
                ->orderBy('id_boq')
                ->simplePaginate(20, ['designator', 'item_name', 'unit', 'quantity_plan'], 'boq_page')
                ->withQueryString();
        }

        abort_if($modal && ! $legacyBoq, 404);

        $view = view('admin.program.pt3-read', [
            'lops' => $lops,
            'hasPreparation' => $hasPreparation,
            'search' => $search,
            'status' => $status,
            'lopId' => $lopId,
            'selectedLop' => $selectedLop,
            'legacyBoq' => $legacyBoq,
            'statusOptions' => $this->statusProgressOptions(),
        ]);

        return $modal ? $view->fragment('legacy-boq-detail') : $view;
    }

    public function osp(Request $request)
    {
        $data = $this->getProgramData($request, 'OSP');
        return view($this->viewForRole('osp'), $data);
    }

    public function nodeb(Request $request)
    {
        $data = $this->getProgramData($request, 'NODE B');
        return view($this->viewForRole('nodeb'), $data);
    }

    public function hem(Request $request)
    {
        $data = $this->getProgramData($request, 'HEM');
        return view($this->viewForRole('hem'), $data);
    }

    public function olo(Request $request)
    {
        $data = $this->getProgramData($request, 'OLO');
        return view($this->viewForRole('olo'), $data);
    }

    public function konstruk(Request $request)
    {
        // Role super_tif & tif tidak boleh melihat project Konstruksi Eksternal
        // sama sekali (role PM TETAP boleh, sesuai permintaan user).
        if (in_array(auth()->user()?->role, ['super_tif', 'tif'], true)) {
            abort(403, 'Program Konstruksi Eksternal tidak tersedia untuk role ini.');
        }

        $data = $this->getProgramData($request, 'Konstruksi Eksternal');
        return view($this->viewForRole('konstruk'), $data);
    }

    /**
     * Terapkan filter search/region/branch/status_progress ke query DB raw
     * (dipakai khusus export supaya tidak perlu load relasi Eloquent yang
     * berat untuk seluruh data yang cocok filter, bukan cuma 1 halaman).
     * Polanya disamakan dengan ImportController::applyRegularPidFilters().
     */
    private function applyProgramExportFilters($query, Request $request, array $regions): void
    {
        $search = trim((string) $request->input('search', ''));

        if ($search !== '') {
            $like = '%' . $search . '%';

            $query->where(function ($q) use ($like) {
                $q->where('p.pid', 'like', $like)
                    ->orWhere('p.pid_sap', 'like', $like)
                    ->orWhere('p.project_name', 'like', $like)
                    ->orWhere('p.mitra_name', 'like', $like)
                    ->orWhereExists(function ($l) use ($like) {
                        $l->selectRaw('1')
                            ->from('lops as lx')
                            ->whereColumn('lx.project_id', 'p.id_project')
                            ->where(function ($x) use ($like) {
                                $x->where('lx.lop_name', 'like', $like)
                                    ->orWhere('lx.id_ihld', 'like', $like)
                                    ->orWhere('lx.branch', 'like', $like)
                                    ->orWhere('lx.sto', 'like', $like);
                            });
                    });
            });
        }

        if ($request->filled('region')) {
            $region = strtoupper(trim((string) $request->region));

            if (isset($regions[$region])) {
                $branches = $regions[$region];

                $query->whereExists(function ($l) use ($branches) {
                    $l->selectRaw('1')
                        ->from('lops as lx')
                        ->whereColumn('lx.project_id', 'p.id_project')
                        ->whereIn(DB::raw('UPPER(TRIM(lx.branch))'), $branches);
                });
            }
        }

        if ($request->filled('branch')) {
            $branch = strtoupper(trim((string) $request->branch));

            $query->whereExists(function ($l) use ($branch) {
                $l->selectRaw('1')
                    ->from('lops as lx')
                    ->whereColumn('lx.project_id', 'p.id_project')
                    ->whereRaw('UPPER(TRIM(lx.branch)) = ?', [$branch]);
            });
        }

        $statusProgress = $request->input('status_progress', $request->input('status_project'));
        if ($statusProgress) {
            $query->whereExists(function ($lopQuery) use ($statusProgress) {
                $lopQuery->selectRaw('1')
                    ->from('lops as ls')
                    ->whereColumn('ls.project_id', 'p.id_project')
                    ->where('ls.status_progress', $statusProgress);
            });
        }
    }

    /**
     * Export data LOP per program ke Excel -- mengikuti filter yang sedang
     * aktif di halaman (search/region/branch/status_progress), ATAU seluruh
     * data kalau tidak ada filter aktif (link "Download Semua" mengarah ke
     * URL tanpa query string). Polanya disamakan dengan
     * ImportController::exportPid()/exportBoq().
     */
    private function exportProgramLop(Request $request, string $programName)
    {
        $regions = $this->pidRegions();

        $allPt3 = $programName === 'PT 3';
        $base = DB::table('projects as p')->whereIn('p.program', $allPt3 ? Project::PT3_INTERNAL_PROGRAMS : [$programName])
            ->when($allPt3, fn ($query) => $query->where(fn ($query) => $query->where('p.customer_id', 1)->orWhereNull('p.customer_id')));
        $this->applyProgramExportFilters($base, $request, $regions);

        $rows = (clone $base)
            ->leftJoin('lops as l', 'l.project_id', '=', 'p.id_project')
            ->tap(fn ($query) => app(AdminTifAreaScope::class)->apply($query, $request->user(), 'l'))
            ->when($allPt3 && $request->integer('lop_id') > 0, fn ($query) => $query->where('l.id_lop', $request->integer('lop_id')))
            ->leftJoin('pro_assign as pa', 'pa.project_id', '=', 'p.id_project')
            ->leftJoin('users as uw', 'uw.id_user', '=', 'pa.waspang_id')
            ->leftJoin('users as ut', 'ut.id_user', '=', 'pa.teknisi_id')
            ->orderByDesc('p.id_project')
            ->get([
                'p.pid',
                'p.pid_sap',
                'p.project_name',
                'p.program',
                'p.execution_type',
                'l.status_progress',
                'p.mitra_name',
                'l.id_ihld',
                'l.lop_name',
                'l.branch',
                'l.sto',
                'uw.name as waspang_name',
                'ut.name as teknisi_name',
            ]);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data LOP ' . Str::limit($programName, 25, ''));

        $headers = [
            'PID', 'PID SAP', 'Nama Project', 'Program', 'Execution Type', 'Status Progress',
            'Mitra', 'ID IHLD', 'Nama LOP', 'Branch', 'STO', 'Waspang', 'Teknisi',
        ];

        $sheet->fromArray($headers, null, 'A1');

        $rowIndex = 2;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row->pid ?? '-',
                $row->pid_sap ?? '-',
                $row->project_name ?? '-',
                $row->program ?? '-',
                $row->execution_type ?? '-',
                $row->status_progress ?? '-',
                $row->mitra_name ?? '-',
                $row->id_ihld ?? '-',
                $row->lop_name ?? '-',
                $row->branch ?? '-',
                $row->sto ?? '-',
                $row->waspang_name ?? '-',
                $row->teknisi_name ?? '-',
            ], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        $lastColumn = $sheet->getHighestColumn();
        $lastRow = $sheet->getHighestRow();

        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('DBEAFE');

        foreach (range('A', $lastColumn) as $columnId) {
            $sheet->getColumnDimension($columnId)->setAutoSize(true);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastColumn . $lastRow);

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $fileName = 'data-lop-' . Str::slug($programName) . '-' . now()->format('Y-m-d_His') . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportOsp(Request $request)
    {
        return $this->exportProgramLop($request, 'OSP');
    }

    public function exportPt3(Request $request)
    {
        return $this->exportProgramLop($request, 'PT 3');
    }

    public function exportNodeb(Request $request)
    {
        return $this->exportProgramLop($request, 'NODE B');
    }

    public function exportHem(Request $request)
    {
        return $this->exportProgramLop($request, 'HEM');
    }

    public function exportOlo(Request $request)
    {
        return $this->exportProgramLop($request, 'OLO');
    }

    public function exportKonstruk(Request $request)
    {
        if (in_array(auth()->user()?->role, ['super_tif', 'tif'], true)) {
            abort(403, 'Program Konstruksi Eksternal tidak tersedia untuk role ini.');
        }

        return $this->exportProgramLop($request, 'Konstruksi Eksternal');
    }

    /**
     * MENU BARU: "Project ID > PT 2" (permintaan user 2026-09-17) -- daftar
     * read-only LOP PT2 utk role pm/tif, mirip pola OSP/NODE B/HEM/OLO di
     * atas, TAPI:
     * - Query-nya BUKAN dari getProgramData() (itu khusus tabel
     *   projects/lops Regular) -- data PT2 disimpan di pt2_projects/pt2_lops
     *   (model Pt2Project/Pt2Lop), jadi dibuatkan getPt2ProgramData()
     *   terpisah di bawah.
     * - 1 baris tabel = 1 LOP PT2 (bukan 1 Project spt punya Regular),
     *   krn 1 Project PT2 bisa punya lebih dari 1 LOP (unique key
     *   pt2_project_id+id_ihld) -- konsisten dgn cara data PT2 diperlakukan
     *   di modal detail Report Deployment PT2 & Matrix PT2 (per-LOP, bukan
     *   per-Project).
     * - View-nya SELALU pm.program.pt2 (list read-only sederhana, TANPA aksi
     *   Assign/Edit/Delete/Import spt punya admin.pt2.index) -- kalau yang
     *   akses role admin/superadmin/super_tif/officer (route ini sengaja
     *   dibuka lintas role sama spt program lain di atas), dialihkan ke
     *   admin.pt2.index yang sudah ada & lebih lengkap, DRPD dibuatkan view
     *   admin.program.pt2 yang isinya cuma duplikat read-only percuma.
     */
    public function pt2(Request $request)
    {
        return $this->showPt2Program($request, false);
    }

    public function pt2Untsel(Request $request)
    {
        return $this->showPt2Program($request, true);
    }

    private function showPt2Program(Request $request, bool $untsel)
    {
        $role = $request->user()->role;
        if (! in_array($role, ['tif', 'pm', 'admin_tif'], true)) {
            return app(AdminPt2Controller::class)->index($request, $untsel);
        }

        if ($role === 'admin_tif' && $request->boolean('modal')) {
            return $this->pt2DetailForAdminTif($request, $untsel);
        }

        return view('pm.program.pt2', $this->getPt2ProgramData($request, $untsel) + [
            'adminTif' => $role === 'admin_tif',
        ]);
    }

    private function pt2DetailForAdminTif(Request $request, bool $untsel)
    {
        $data = $request->validate(['lop_id' => 'required|integer|min:1']);
        $lop = Pt2Lop::query()
            ->whereHas('project', fn ($project) => $project->forUntsel($untsel))
            ->tap(fn ($query) => app(AdminTifAreaScope::class)->apply($query, $request->user(), 'pt2_lops', true))
            ->with(['project', 'assignment.teknisi:id_user,name,mitra_name'])
            ->findOrFail($data['lop_id']);
        $items = $lop->boqItems()->orderBy('id_pt2_boq')
            ->simplePaginate(25, ['designator', 'item_name', 'unit', 'quantity_plan'])
            ->withQueryString();

        return view('admin.program.partials.pt2-lop-detail', [
            'lop' => $lop,
            'items' => $items,
            'statusLabel' => $this->pt2StatusProgressOptions()[$lop->status_progress] ?? $lop->status_progress,
            'progress' => $lop->progressSummary(),
        ]);
    }

    /**
     * Engine data utk halaman Project ID > PT 2 (lihat pt2() di atas).
     * 1 baris = 1 Pt2Lop (join ke Pt2Project via relasi project()).
     */
    private function getPt2ProgramData(Request $request, bool $untsel): array
    {
        $search = $request->input('search');
        $branch = $request->input('branch');
        $region = $request->input('region');
        $statusProgress = $request->input('status_progress', $request->input('status_project'));
        $regions = $this->pidRegions();

        $scopeProgram = fn ($query) => $query->forUntsel($untsel);
        $query = Pt2Lop::with([
            'project',
            'assignment.teknisi',
            'evidences:pt2_lop_id,stage',
            'surveys:pt2_lop_id',
            'mancores:pt2_lop_id',
            'dismantles:pt2_lop_id',
        ])->whereHas('project', $scopeProgram);
        if ($request->user()->role !== 'admin_tif') {
            $query->with('boqItems:pt2_lop_id,designator,item_name,unit,quantity_plan');
        }
        $areaScope = app(AdminTifAreaScope::class);
        $areaScope->apply($query, $request->user(), 'pt2_lops', true);
        if ($request->integer('lop_id') > 0) {
            $query->whereKey($request->integer('lop_id'));
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('lop_name', 'like', "%{$search}%")
                  ->orWhere('id_ihld', 'like', "%{$search}%")
                  ->orWhere('sto', 'like', "%{$search}%")
                  ->orWhere('branch', 'like', "%{$search}%")
                  ->orWhere('mitra_name', 'like', "%{$search}%")
                  ->orWhereHas('project', function ($qp) use ($search) {
                      $qp->where('project_name', 'like', "%{$search}%")
                         ->orWhere('pid', 'like', "%{$search}%")
                         ->orWhere('pid_sap', 'like', "%{$search}%");
                  });
            });
        }

        // Region: sama pola dgn getProgramData() -- branch pakai fallback ke
        // pt2_projects.branch kalau pt2_lops.branch kosong (pola yang sudah
        // ada di DashboardPmController utk cube/matrix PT2).
        if ($region) {
            $regionKey = strtoupper(trim((string) $region));
            if (isset($regions[$regionKey])) {
                $query->whereRaw(
                    "UPPER(TRIM(COALESCE(NULLIF(TRIM(branch), ''), (SELECT branch FROM pt2_projects WHERE pt2_projects.id_pt2_project = pt2_lops.pt2_project_id)))) IN (" .
                    implode(',', array_fill(0, count($regions[$regionKey]), '?')) . ')',
                    $regions[$regionKey]
                );
            }
        }

        if ($branch) {
            $query->whereRaw(
                "UPPER(TRIM(COALESCE(NULLIF(TRIM(branch), ''), (SELECT branch FROM pt2_projects WHERE pt2_projects.id_pt2_project = pt2_lops.pt2_project_id)))) = ?",
                [strtoupper(trim((string) $branch))]
            );
        }

        if ($statusProgress) {
            $query->where('status_progress', $statusProgress);
        }

        $perPage = (int) $request->input('per_page', 10);
        $perPage = in_array($perPage, [10, 20, 50, 100], true) ? $perPage : 10;
        $lops = $query->latest('updated_at')->paginate($perPage)->withQueryString();

        $branches = Pt2Lop::whereHas('project', $scopeProgram)->whereNotNull('branch')
            ->tap(fn ($query) => $areaScope->apply($query, $request->user(), 'pt2_lops', true))
            ->where('branch', '!=', '')
            ->distinct()
            ->orderBy('branch')
            ->pluck('branch');

        return [
            'lops' => $lops,
            'branches' => $branches,
            'regions' => $regions,
            'statusOptions' => $this->pt2StatusProgressOptions(),
            'programName' => $untsel ? Pt2Project::PROGRAM_UNTSEL : 'PT 2',
            'programRoute' => $untsel ? 'program.pt2-untsel' : 'program.pt2',
        ];
    }

    /**
     * Opsi status_progress PT2 -- istilah BARU hasil Section BM
     * ANALISA_REFACTOR_PERSIAPAN.md (inisiasi/survey/instalasi/finishing/
     * fi_ogp_golive/golive/drop), BUKAN ProjectStage::active() (itu master
     * stage Regular, tidak dipakai PT2).
     */
    private function pt2StatusProgressOptions(): array
    {
        return [
            'inisiasi' => 'Inisiasi',
            'survey' => 'Survey',
            'instalasi' => 'Instalasi',
            'finishing' => 'Finishing',
            'fi_ogp_golive' => 'FI-OGP Golive',
            'golive' => 'Golive',
            'drop' => 'Drop',
        ];
    }

    /**
     * Export data LOP PT2 ke Excel -- mengikuti filter yang aktif, pola sama
     * dgn exportProgramLop() (Regular) tapi query dari pt2_lops/pt2_projects.
     */
    public function exportPt2(Request $request)
    {
        $regions = $this->pidRegions();
        $untsel = $request->routeIs('program.pt2-untsel.export');
        $programName = $untsel ? Pt2Project::PROGRAM_UNTSEL : 'PT 2';

        $base = DB::table('pt2_lops as l')
            ->join('pt2_projects as p', 'l.pt2_project_id', '=', 'p.id_pt2_project')
            ->tap(fn ($query) => app(AdminTifAreaScope::class)->apply($query, $request->user(), 'l', true, 'p'))
            ->whereIn('p.id_pt2_project', Pt2Project::forUntsel($untsel)->select('id_pt2_project'));
        if ($request->integer('lop_id') > 0) {
            $base->where('l.id_pt2_lop', $request->integer('lop_id'));
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $base->where(function ($q) use ($like) {
                $q->where('l.lop_name', 'like', $like)
                    ->orWhere('l.id_ihld', 'like', $like)
                    ->orWhere('l.sto', 'like', $like)
                    ->orWhere('l.branch', 'like', $like)
                    ->orWhere('l.mitra_name', 'like', $like)
                    ->orWhere('p.project_name', 'like', $like)
                    ->orWhere('p.pid', 'like', $like)
                    ->orWhere('p.pid_sap', 'like', $like);
            });
        }

        if ($request->filled('region')) {
            $region = strtoupper(trim((string) $request->region));
            if (isset($regions[$region])) {
                $branches = $regions[$region];
                $base->whereRaw(
                    "UPPER(TRIM(COALESCE(NULLIF(TRIM(l.branch), ''), p.branch))) IN (" .
                    implode(',', array_fill(0, count($branches), '?')) . ')',
                    $branches
                );
            }
        }

        if ($request->filled('branch')) {
            $branch = strtoupper(trim((string) $request->branch));
            $base->whereRaw(
                "UPPER(TRIM(COALESCE(NULLIF(TRIM(l.branch), ''), p.branch))) = ?",
                [$branch]
            );
        }

        $statusProgress = $request->input('status_progress', $request->input('status_project'));
        if ($statusProgress) {
            $base->where('l.status_progress', $statusProgress);
        }

        $rows = (clone $base)
            ->leftJoin('pt2_assignments as pa', 'pa.pt2_lop_id', '=', 'l.id_pt2_lop')
            ->leftJoin('users as ut', 'ut.id_user', '=', 'pa.teknisi_id')
            ->orderByDesc('l.id_pt2_lop')
            ->get([
                'p.pid',
                'p.pid_sap',
                'p.project_name',
                'p.program',
                'l.status_progress',
                'l.mitra_name',
                'l.id_ihld',
                'l.lop_name',
                DB::raw("COALESCE(NULLIF(TRIM(l.branch), ''), p.branch) as branch"),
                'l.sto',
                'ut.name as teknisi_name',
            ]);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data LOP '.$programName);

        $headers = [
            'PID', 'PID SAP', 'Nama Project', 'Program', 'Status Progress',
            'Mitra', 'ID IHLD', 'Nama LOP', 'Branch', 'STO', 'Teknisi',
        ];

        $sheet->fromArray($headers, null, 'A1');

        $rowIndex = 2;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row->pid ?? '-',
                $row->pid_sap ?? '-',
                $row->project_name ?? '-',
                $row->program ?? '-',
                $row->status_progress ?? '-',
                $row->mitra_name ?? '-',
                $row->id_ihld ?? '-',
                $row->lop_name ?? '-',
                $row->branch ?? '-',
                $row->sto ?? '-',
                $row->teknisi_name ?? '-',
            ], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        $lastColumn = $sheet->getHighestColumn();
        $lastRow = $sheet->getHighestRow();

        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('DBEAFE');

        foreach (range('A', $lastColumn) as $columnId) {
            $sheet->getColumnDimension($columnId)->setAutoSize(true);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastColumn . $lastRow);

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $fileName = 'data-lop-'.($untsel ? 'pt2-untsel' : 'pt2').'-'.now()->format('Y-m-d_His').'.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
