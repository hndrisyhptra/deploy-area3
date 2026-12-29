<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Lop;
use App\Models\BoqItem;
use App\Models\Designator;
use App\Models\Evidence;
use App\Models\ProjectAssignment;
use App\Models\ProjectStage;
use App\Models\ImportLog;
use App\Models\Customer;
use App\Models\Pt2Project;
use App\Models\Pt2Lop;
use App\Models\SurveyPt2;
use App\Models\Pt2Evidence;
use App\Models\DismantlePt2;
use App\Models\MancorePt2;
use App\Models\Package as PackageModel;
use App\Models\DesignatorPackagePrice;
use App\Services\AdminTifAreaScope;
use App\Services\BoqWorkbookExport;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

use App\Jobs\ProcessPidImportJob;
use App\Jobs\ProcessBoqImportJob;
use App\Models\ImportProcess;
use App\Models\Pt3Preparation;
use App\Services\DatabaseSchemaInspector;
use App\Services\Pt3PreparationWorkflow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use Throwable;


class ImportController extends Controller
{
    private function importCategories(Request $request): array
    {
        $role = $request->user()->role;
        $categories = ImportProcess::PROJECT_CATEGORIES;
        if (! in_array($role, ['admin_tif', 'superadmin'], true)
            || ! app(\App\Services\DatabaseSchemaInspector::class)->hasTable('pt3_preparations')) {
            unset($categories['internal']);
        }

        return $categories;
    }

    private function scopedProjectImports(Request $request, array $categories): \Illuminate\Database\Eloquent\Builder
    {
        return ImportProcess::where('import_type', ImportProcess::TYPE_PID)
            ->whereIn('project_type', array_keys($categories))
            ->when($request->user()->role === 'admin_tif', fn ($query) => $query->where('uploaded_by', $request->user()->getKey()))
            ->where(fn ($query) => $query->whereIn('project_type', ImportProcess::PT2_CATEGORIES)
                ->orWhere(fn ($ihld) => $ihld->where('project_type', 'internal')
                    ->where('summary->options->identity', 'ihld')
                    ->where('uploaded_by', $request->user()->getKey())));
    }

    public function pidIndex(Request $request)
    {
        $categories = $this->importCategories($request);
        $requestedCategory = $request->old('project_type', $request->query('project_type'));
        $selectedCategory = is_string($requestedCategory) && isset($categories[$requestedCategory])
            ? $requestedCategory
            : array_key_first($categories);
        $pidImports = $this->scopedProjectImports($request, $categories);

        $importProcesses = (clone $pidImports)
            ->with('uploader')
            ->latest('id_import')
            ->limit(5)
            ->get();

        $lastProcess = $importProcesses->first();

        return view('admin.import.pid', compact(
            'categories',
            'selectedCategory',
            'importProcesses',
            'lastProcess'
        ));
    }


    public function importPid(Request $request)
    {
        if ($request->user()->role === 'admin_tif' && $request->user()->ihldAreaCode() === null) {
            throw ValidationException::withMessages(['file' => 'Tetapkan Area Admin TIF sebelum mengimpor LOP.']);
        }

        if ($request->routeIs('pt3.preparation.import')) {
            $request->merge(['project_type' => 'internal']);
        } elseif ($request->routeIs('admin.import.pt2.upload')) {
            $request->merge(['project_type' => 'pt2']);
        }

        $categories = $this->importCategories($request);
        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls,csv',
                'max:102400', // 100 MB (KB)
            ],
            'project_type' => [
                'required',
                \Illuminate\Validation\Rule::in(array_keys($categories)),
            ],
        ]);

        $projectType = $validated['project_type'];

        $file = $request->file('file');
        $originalFileName = $file->getClientOriginalName();

        $storedPath = null;
        $import = null;

        try {
            $storedPath = $file->store('imports/pid', 'local');

            $currentUserId = auth()->user()->id_user
                ?? auth()->id();

            $import = ImportProcess::query()->create([
                'uuid' => (string) Str::uuid(),
                'import_type' => ImportProcess::TYPE_PID,
                'project_type' => $projectType,
                'customer_id' => 1,
                'original_file_name' => $originalFileName,
                'stored_file_path' => $storedPath,
                'disk' => 'local',
                'status' => ImportProcess::STATUS_QUEUED,
                'current_stage' => 'Menunggu background worker',
                'progress' => 0,
                'total_rows' => 0,
                'processed_rows' => 0,
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'created_count' => 0,
                'updated_count' => 0,
                'unchanged_count' => 0,
                'skipped_count' => 0,
                'summary' => ['options' => ['identity' => 'ihld']],
                'uploaded_by' => $currentUserId,
            ]);

            ProcessPidImportJob::dispatch($import->id_import);

            return redirect()
                ->route('admin.import.pid', [
                    'import_uuid' => $import->uuid,
                    'project_type' => $projectType,
                ])
                ->with(
                    'success',
                    "File {$originalFileName} berhasil diterima dan masuk antrean import."
                );
        } catch (\Throwable $e) {
            if ($import) {
                $import->update([
                    'status' => ImportProcess::STATUS_FAILED,
                    'current_stage' => 'Gagal menyiapkan background import',
                    'error_message' => mb_substr($e->getMessage(), 0, 65000),
                    'finished_at' => now(),
                ]);
            } elseif ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }

            report($e);

            return back()
                ->withInput()
                ->with('error', 'File gagal masuk antrean import: ' . $e->getMessage());
        }
    }


    private function pidImportRecordQuery(string $uuid): \Illuminate\Database\Eloquent\Builder
    {
        $request = request();

        return $this->scopedProjectImports($request, $this->importCategories($request))
            ->where('uuid', $uuid)
            ->when($request->routeIs('pt3.preparation.import.*'), fn ($query) => $query->where('project_type', 'internal'));
    }

    public function importPidStatus(string $uuid)
    {
        $import = $this->pidImportRecordQuery($uuid)
            ->with('uploader')
            ->firstOrFail();

        $errors = [];

        if ($import->isFinished()) {
            $errors = $import->errors()
                ->orderBy('row_number')
                ->limit(10)
                ->get([
                    'row_number',
                    'pid_sap',
                    'id_ihld',
                    'nama_lop',
                    'error_code',
                    'message',
                ])
                ->map(fn ($error) => [
                    'row_number' => $error->row_number,
                    'pid_sap' => $error->pid_sap,
                    'id_ihld' => $error->id_ihld,
                    'nama_lop' => $error->nama_lop,
                    'error_code' => $error->error_code,
                    'message' => $error->message,
                ])
                ->values();
        }

        $uploaderName = $import->uploader?->name
            ?? $import->uploader?->full_name
            ?? $import->uploader?->username
            ?? $import->uploader?->email
            ?? ($import->uploaded_by ? 'User #' . $import->uploaded_by : '-');

        return response()->json([
            'success' => true,
            'data' => [
                'uuid' => $import->uuid,
                'file_name' => $import->original_file_name,
                'import_type' => $import->import_type,
                'project_type' => $import->project_type,
                'customer_id' => $import->customer_id,

                'status' => $import->status,
                'stage' => $import->current_stage,
                'progress' => min(100, max(0, (int) $import->progress)),

                'total_rows' => (int) $import->total_rows,
                'processed_rows' => (int) $import->processed_rows,
                'valid_rows' => (int) $import->valid_rows,
                'invalid_rows' => (int) $import->invalid_rows,

                ...$import->projectImportLopCounts(),
                'unchanged_count' => (int) $import->unchanged_count,
                'skipped_count' => (int) $import->skipped_count,

                'summary' => $import->summary ?? [],
                'error_message' => $import->error_message,

                'uploaded_by' => $import->uploaded_by,
                'uploader' => [
                    'id' => $import->uploaded_by,
                    'name' => $uploaderName,
                    'email' => $import->uploader?->email,
                ],

                'started_at' => optional($import->started_at)?->format('Y-m-d H:i:s'),
                'finished_at' => optional($import->finished_at)?->format('Y-m-d H:i:s'),

                'errors' => $errors,

                // Tombol ini hanya dipakai Blade jika invalid_rows > 0.
                'error_download_url' => (int) $import->invalid_rows > 0
                    ? route('admin.import.pid.errors.download', $import->uuid)
                    : null,
            ],
        ])->header(
            'Cache-Control',
            'no-store, no-cache, must-revalidate, max-age=0'
        );
    }


    public function downloadPidImportErrors(string $uuid)
    {
        $import = $this->pidImportRecordQuery($uuid)->firstOrFail();

        if ((int) $import->invalid_rows <= 0) {
            abort(404, 'Import ini tidak memiliki row invalid.');
        }

        $downloadName = 'pid-import-errors-'
            . $import->uuid
            . '.csv';

        return response()->streamDownload(function () use ($import) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM agar Excel Windows membaca teks Indonesia dengan benar.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Row',
                'PID SAP',
                'ID IHLD',
                'Nama LOP',
                'Error Code',
                'Keterangan',
            ]);

            $import->errors()
                ->orderBy('row_number')
                ->chunkById(
                    500,
                    function ($errors) use ($handle) {
                        foreach ($errors as $error) {
                            fputcsv($handle, [
                                $error->row_number,
                                $error->pid_sap,
                                $error->id_ihld,
                                $error->nama_lop,
                                $error->error_code,
                                $error->message,
                            ]);
                        }
                    },
                    'id_error'
                );

            fclose($handle);
        }, $downloadName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public function exportPid(\Illuminate\Http\Request $request)
    {
        $regions = $this->pidRegions();
        $dataType = $request->input('type', 'regular');

        if (!in_array($dataType, ['regular', 'pt2'], true)) {
            $dataType = 'regular';
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        if ($dataType === 'pt2') {
            $sheet->setTitle('Data PID PT2');

            $base = \Illuminate\Support\Facades\DB::table('pt2_projects as p');
            $this->applyPt2PidFilters($base, $request, $regions);

            $assignmentSub = \Illuminate\Support\Facades\DB::table('pt2_assignments')
                ->select('pt2_lop_id')
                ->selectRaw('COUNT(*) as assignment_count')
                ->groupBy('pt2_lop_id');

            $boqSub = \Illuminate\Support\Facades\DB::table('pt2_boq_items')
                ->select('pt2_lop_id')
                ->selectRaw('COUNT(*) as boq_count')
                ->groupBy('pt2_lop_id');

            $rows = (clone $base)
                ->leftJoin('pt2_lops as l', 'l.pt2_project_id', '=', 'p.id_pt2_project')
                ->leftJoinSub($assignmentSub, 'a', fn ($join) => $join->on('a.pt2_lop_id', '=', 'l.id_pt2_lop'))
                ->leftJoinSub($boqSub, 'b', fn ($join) => $join->on('b.pt2_lop_id', '=', 'l.id_pt2_lop'))
                ->orderByDesc('p.id_pt2_project')
                ->orderBy('l.id_pt2_lop')
                ->select([
                    'p.pid',
                    'p.pid_sap',
                    'p.project_name',
                    'p.program',
                    'l.id_ihld',
                    'l.lop_name',
                    'l.pid_sap as lop_pid_sap',
                    'l.branch',
                    'l.sto',
                    'l.batch',
                    'l.status_progress',
                    'l.package_id',
                    'l.is_golive as lop_golive',
                    'l.sdi_approval_status as lop_sdi_approval',
                    \Illuminate\Support\Facades\DB::raw('COALESCE(a.assignment_count, 0) as assignment_count'),
                    \Illuminate\Support\Facades\DB::raw('COALESCE(b.boq_count, 0) as boq_count'),
                ])->cursor();

            $headers = [
                'PID', 'PID SAP', 'Nama Project', 'Program',
                'ID IHLD', 'Nama LOP', 'PID SAP LOP', 'Branch', 'STO', 'Batch',
                'Status Progress', 'Package ID', 'Go Live LOP', 'SDI Approval LOP',
                'Jumlah Assignment', 'Jumlah Item BOQ',
            ];

            $sheet->fromArray($headers, null, 'A1');

            $rowIndex = 2;
            foreach ($rows as $row) {
                $sheet->fromArray([
                    $row->pid ?? '-',
                    $row->pid_sap ?? '-',
                    $row->project_name ?? '-',
                    $row->program ?? '-',
                    $row->id_ihld ?? '-',
                    $row->lop_name ?? '-',
                    $row->lop_pid_sap ?? '-',
                    $row->branch ?? '-',
                    $row->sto ?? '-',
                    $row->batch ?? '-',
                    $row->status_progress ?? '-',
                    $row->package_id ?? '-',
                    $row->lop_golive ?? '-',
                    $row->lop_sdi_approval ?? '-',
                    (int) $row->assignment_count,
                    (int) $row->boq_count,
                ], null, 'A' . $rowIndex);
                $rowIndex++;
            }
        } else {
            $sheet->setTitle('Data PID Regular');

            $base = \Illuminate\Support\Facades\DB::table('projects as p');
            $this->applyRegularPidFilters($base, $request, $regions);

            // Revisi (permintaan user 2026-09-17): endpoint ini SEKARANG juga
            // dipakai tombol "Download PT 3" di Dashboard PM/TIF (route
            // program.download-lop, lihat routes/web.php) -- role tif TIDAK
            // boleh lihat program Konstruksi Eksternal sama sekali (konsisten
            // dgn exclude di tempat lain: index(), program.konstruk,
            // Reporting Deployment). Role admin/superadmin/super_tif/officer/pm
            // yang akses via admin.data-pid.export atau program.download-lop
            // TETAP dapat data lengkap.
            if (auth()->user()?->role === 'tif') {
                $base->whereRaw('UPPER(TRIM(p.program)) != ?', ['KONSTRUKSI EKSTERNAL']);
            }

            $rows = (clone $base)
                ->leftJoin('lops as l', 'l.project_id', '=', 'p.id_project')
                ->orderByDesc('p.id_project')
                ->orderBy('l.id_lop')
                ->select([
                    'p.pid',
                    'p.pid_sap',
                    'p.project_name',
                    'p.program',
                    'p.execution_type',
                    'l.id_ihld',
                    'l.lop_name',
                    'l.program_sap',
                    'l.tematik',
                    'l.sto',
                    'l.branch',
                    'l.batch',
                    'l.no_sp',
                    'l.tgl_sp',
                    'l.tgl_toc',
                    'l.mitra_name',
                    'l.status_progress',
                    'l.sdi_approval_status',
                    'l.is_golive',
                ])->cursor();

            $headers = [
                'PID', 'PID SAP', 'Nama Project', 'Program', 'Execution Type', 'Status Progress',
                'ID IHLD', 'Nama LOP', 'Program SAP', 'Tematik', 'STO', 'Branch', 'Batch',
                'No SP', 'Tgl SP', 'Tgl TOC', 'Mitra', 'SDI Approval', 'Is Golive',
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
                    $row->id_ihld ?? '-',
                    $row->lop_name ?? '-',
                    $row->program_sap ?? '-',
                    $row->tematik ?? '-',
                    $row->sto ?? '-',
                    $row->branch ?? '-',
                    $row->batch ?? '-',
                    $row->no_sp ?? '-',
                    $row->tgl_sp ?? '-',
                    $row->tgl_toc ?? '-',
                    $row->mitra_name ?? '-',
                    $row->sdi_approval_status ?? '-',
                    $row->is_golive ?? 0,
                ], null, 'A' . $rowIndex);
                $rowIndex++;
            }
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

        $fileName = 'data-pid-' . $dataType . '-' . now()->format('Y-m-d_His') . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * MENU BARU: "Download Semua LOP" (permintaan user 2026-09-17) -- khusus
     * role superadmin, halaman sederhana berisi 2 tombol besar "Download
     * PT 3" & "Download PT 2" (TIDAK ada KPI/filter/tabel kompleks spt
     * halaman Data PID -- itu tetap ada terpisah utk yang butuh filter).
     * Tombolnya link ke route admin.data-pid.export yang SUDAH ADA
     * (type=regular/pt2) -- endpoint yang SAMA dgn dipakai tombol "Download
     * Excel" di halaman Data PID (1 sumber kebenaran, bukan diduplikasi).
     */
    public function downloadLopPage()
    {
        $totalRegularLop = \Illuminate\Support\Facades\DB::table('lops')->count();
        $totalPt2Lop = \Illuminate\Support\Facades\DB::table('pt2_lops')->count();

        return view('admin.download_lop', compact('totalRegularLop', 'totalPt2Lop'));
    }

private function normalizePidProgram(?string $program, bool $isPt2): ?string
{
    if ($isPt2) {
        return 'PT 2';
    }

    if (!$program) {
        return null;
    }

    $normalized = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $program));

    return match ($normalized) {
        'PT2', 'PT02'   => 'PT 2',
        'NODEB', 'NODE0B' => 'NODE B',
        default         => trim($program),
    };
}

private function nonBlankPidPayload(array $payload): array
{
    return array_filter(
        $payload,
        static fn ($value) => $value !== null && $value !== ''
    );
}

private function pidRegions(): array
{
    return [
        'JATIM' => ['SIDOARJO', 'SURABAYA', 'MADIUN', 'JEMBER', 'LAMONGAN', 'MALANG'],
        'JATENG DIY' => ['YOGYAKARTA', 'SEMARANG', 'PURWOKERTO', 'PEKALONGAN', 'SURAKARTA', 'MAGELANG'],
        'BALNUS' => ['DENPASAR', 'KUPANG', 'MATARAM', 'FLORES'],
    ];
}

private function applyRegularPidFilters($query, \Illuminate\Http\Request $request, array $regions): void
{
    $search = trim((string) $request->input('search', ''));

    if ($search !== '') {
        $like = '%' . $search . '%';

        $query->where(function ($q) use ($like) {
            $q->where('p.pid', 'like', $like)
                ->orWhere('p.pid_sap', 'like', $like)
                ->orWhere('p.project_name', 'like', $like)
                ->orWhere('p.program', 'like', $like)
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
                    ->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(lx.branch))'), $branches);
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

    if ($request->filled('program')) {
        $query->where('p.program', $request->program);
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

private function applyPt2PidFilters($query, \Illuminate\Http\Request $request, array $regions): void
{
    $search = trim((string) $request->input('search', ''));

    if ($search !== '') {
        $like = '%' . $search . '%';

        $query->where(function ($q) use ($like) {
            $q->where('p.pid', 'like', $like)
                ->orWhere('p.pid_sap', 'like', $like)
                ->orWhere('p.project_name', 'like', $like)
                ->orWhere('p.program', 'like', $like)
                ->orWhereExists(function ($l) use ($like) {
                    $l->selectRaw('1')
                        ->from('pt2_lops as lx')
                        ->whereColumn('lx.pt2_project_id', 'p.id_pt2_project')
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
                    ->from('pt2_lops as lx')
                    ->whereColumn('lx.pt2_project_id', 'p.id_pt2_project')
                    ->whereIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(lx.branch))'), $branches);
            });
        }
    }

    if ($request->filled('branch')) {
        $branch = strtoupper(trim((string) $request->branch));

        $query->whereExists(function ($l) use ($branch) {
            $l->selectRaw('1')
                ->from('pt2_lops as lx')
                ->whereColumn('lx.pt2_project_id', 'p.id_pt2_project')
                ->whereRaw('UPPER(TRIM(lx.branch)) = ?', [$branch]);
        });
    }

    if ($request->filled('program')) {
        $query->where('p.program', $request->program);
    }

    $statusProgress = $request->input('status_progress', $request->input('status_project'));
    if ($statusProgress) {
        $query->whereExists(function ($lopQuery) use ($statusProgress) {
            $lopQuery->selectRaw('1')
                ->from('pt2_lops as ls')
                ->whereColumn('ls.pt2_project_id', 'p.id_pt2_project')
                ->where('ls.status_progress', $statusProgress);
        });
    }
}

    private function scopedBoqImports(): \Illuminate\Database\Eloquent\Builder
    {
        return ImportProcess::where('import_type', ImportProcess::TYPE_BOQ)
            ->when(auth()->user()->role === 'admin_tif', fn ($query) => $query
                ->whereIn('project_type', array_keys(ImportProcess::PROJECT_CATEGORIES))
                ->where('uploaded_by', auth()->id()));
    }

    public function boqIndex(Request $request)
    {
        $categories = ImportProcess::PROJECT_CATEGORIES;
        $requestedCategory = $request->old('project_type', $request->query('project_type'));
        $selectedCategory = is_string($requestedCategory) && isset($categories[$requestedCategory])
            ? $requestedCategory
            : array_key_first($categories);
        $packages = PackageModel::query()
            ->where('customer_id', 1)
            ->orderBy('package_name')
            ->get([
                'id_package',
                'customer_id',
                'package_code',
                'package_name',
            ]);

        $importProcesses = $this->scopedBoqImports()
            ->with('uploader')
            ->whereIn('project_type', array_keys($categories))
            ->latest('id_import')
            ->limit(5)
            ->get();

        $lastProcess = $importProcesses->first();

        return view(
            'admin.import.boq',
            compact(
                'packages',
                'importProcesses',
                'lastProcess',
                'categories',
                'selectedCategory',
            )
        );
    }


    public function importBoq(Request $request)
    {
        if ($request->user()->role === 'admin_tif' && $request->user()->ihldAreaCode() === null) {
            throw ValidationException::withMessages(['file' => 'Tetapkan Area Admin TIF sebelum mengimpor BOQ.']);
        }

        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:102400',
            ],

            // Mapping PID sengaja tidak dibuka pada UI final.
            'mapping_by' => [
                'required',
                'in:id_ihld,lop_name',
            ],

            'project_type' => [
                'required',
                \Illuminate\Validation\Rule::in(array_keys(ImportProcess::PROJECT_CATEGORIES)),
            ],

            'package_id' => [
                'required',
                'integer',
            ],
        ]);

        $projectType = $validated['project_type'];
        $customerId = 1;

        $package = PackageModel::query()
            ->where('id_package', $validated['package_id'])
            ->where('customer_id', $customerId)
            ->first();

        if (!$package) {
            throw ValidationException::withMessages([
                'package_id' => 'Package tidak valid atau tidak sesuai dengan customer yang dipilih.',
            ]);
        }

        $file = $request->file('file');
        $originalFileName = $file->getClientOriginalName();

        $storedPath = null;
        $import = null;

        try {
            $storedPath = $file->store(
                'imports/boq',
                'local'
            );

            $currentUserId =
                auth()->user()->id_user
                ?? auth()->id();

            $import = ImportProcess::query()->create([
                'uuid' => (string) Str::uuid(),

                'import_type' => ImportProcess::TYPE_BOQ,
                'project_type' => $projectType,
                'customer_id' => $customerId,

                'original_file_name' => $originalFileName,
                'stored_file_path' => $storedPath,
                'disk' => 'local',

                'status' => ImportProcess::STATUS_QUEUED,
                'current_stage' => 'Menunggu background worker',
                'progress' => 0,

                'total_rows' => 0,
                'processed_rows' => 0,
                'valid_rows' => 0,
                'invalid_rows' => 0,

                'created_count' => 0,
                'updated_count' => 0,
                'unchanged_count' => 0,
                'skipped_count' => 0,

                'summary' => [
                    'options' => [
                        'mapping_by' => $validated['mapping_by'],
                        'package_id' => (int) $package->id_package,
                        'package_code' => $package->package_code,
                        'package_name' => $package->package_name,
                    ],
                ],

                'error_message' => null,
                'uploaded_by' => $currentUserId,
            ]);

            ProcessBoqImportJob::dispatch(
                $import->id_import
            );

            return redirect()
                ->route(
                    'admin.import.boq',
                    [
                        'import_uuid' => $import->uuid,
                        'project_type' => $projectType,
                    ]
                )
                ->with(
                    'success',
                    "File {$originalFileName} berhasil diterima dan masuk antrean import BOQ."
                );

        } catch (\Throwable $e) {
            if ($import) {
                $import->update([
                    'status' => ImportProcess::STATUS_FAILED,
                    'current_stage' => 'Gagal menyiapkan background import BOQ',
                    'error_message' => mb_substr(
                        $e->getMessage(),
                        0,
                        65000
                    ),
                    'finished_at' => now(),
                ]);
            } elseif ($storedPath) {
                Storage::disk('local')
                    ->delete($storedPath);
            }

            report($e);

            return back()
                ->withInput()
                ->with(
                    'error',
                    'File gagal masuk antrean import BOQ: '
                    . $e->getMessage()
                );
        }
    }


    public function importBoqStatus(string $uuid)
    {
        $import = $this->scopedBoqImports()
            ->with('uploader')
            ->where('uuid', $uuid)
            ->firstOrFail();

        $errors = [];

        if ($import->isFinished()) {
            $errors = $import->errors()
                ->orderBy('row_number')
                ->limit(10)
                ->get([
                    'row_number',
                    'pid_sap',
                    'id_ihld',
                    'nama_lop',
                    'error_code',
                    'message',
                    'row_data',
                ])
                ->map(function ($error) {
                    $rowData = is_array($error->row_data)
                        ? $error->row_data
                        : [];

                    return [
                        'row_number' => $error->row_number,
                        'pid_sap' => $error->pid_sap,
                        'id_ihld' => $error->id_ihld,
                        'nama_lop' => $error->nama_lop,
                        'error_code' => $error->error_code,
                        'message' => $error->message,

                        // BOQ-specific preview fields.
                        'type' => $rowData['type'] ?? null,
                        'header' => $rowData['header'] ?? null,
                        'designator' => $rowData['designator'] ?? null,
                        'qty' => $rowData['qty'] ?? null,
                    ];
                })
                ->values();
        }

        $uploaderName =
            $import->uploader?->name
            ?? $import->uploader?->full_name
            ?? $import->uploader?->username
            ?? $import->uploader?->email
            ?? (
                $import->uploaded_by
                    ? 'User #' . $import->uploaded_by
                    : '-'
            );

        return response()->json([
            'success' => true,

            'data' => [
                'uuid' => $import->uuid,
                'file_name' => $import->original_file_name,

                'import_type' => $import->import_type,
                'project_type' => $import->project_type,
                'customer_id' => $import->customer_id,

                'status' => $import->status,
                'stage' => $import->current_stage,
                'progress' => min(
                    100,
                    max(
                        0,
                        (int) $import->progress
                    )
                ),

                'total_rows' => (int) $import->total_rows,
                'processed_rows' => (int) $import->processed_rows,
                'valid_rows' => (int) $import->valid_rows,
                'invalid_rows' => (int) $import->invalid_rows,

                'created_count' => (int) $import->created_count,
                'updated_count' => (int) $import->updated_count,
                'unchanged_count' => (int) $import->unchanged_count,
                'skipped_count' => (int) $import->skipped_count,

                'summary' => $import->summary ?? [],
                'error_message' => $import->error_message,

                'uploaded_by' => $import->uploaded_by,

                'uploader' => [
                    'id' => $import->uploaded_by,
                    'name' => $uploaderName,
                    'email' => $import->uploader?->email,
                ],

                'started_at' => optional(
                    $import->started_at
                )?->format('Y-m-d H:i:s'),

                'finished_at' => optional(
                    $import->finished_at
                )?->format('Y-m-d H:i:s'),

                'errors' => $errors,

                'error_download_url' =>
                    (int) $import->invalid_rows > 0
                        ? route(
                            'admin.import.boq.errors.download',
                            $import->uuid
                        )
                        : null,
            ],
        ])->header(
            'Cache-Control',
            'no-store, no-cache, must-revalidate, max-age=0'
        );
    }


    public function downloadBoqImportErrors(string $uuid)
    {
        $import = $this->scopedBoqImports()
            ->where('uuid', $uuid)
            ->firstOrFail();

        if ((int) $import->invalid_rows <= 0) {
            abort(
                404,
                'Import BOQ ini tidak memiliki data invalid.'
            );
        }

        $downloadName =
            'boq-import-errors-'
            . $import->uuid
            . '.csv';

        return response()->streamDownload(
            function () use ($import) {
                $handle = fopen(
                    'php://output',
                    'w'
                );

                // UTF-8 BOM agar Excel Windows membaca karakter dengan baik.
                fwrite(
                    $handle,
                    "\xEF\xBB\xBF"
                );

                fputcsv(
                    $handle,
                    [
                        'Type',
                        'Header / LOP',
                        'Row',
                        'PID SAP',
                        'ID IHLD',
                        'Nama LOP',
                        'Designator',
                        'Qty',
                        'Error Code',
                        'Keterangan',
                    ]
                );

                $import->errors()
                    ->orderBy('row_number')
                    ->chunkById(
                        500,
                        function ($errors) use ($handle) {
                            foreach ($errors as $error) {
                                $rowData =
                                    is_array($error->row_data)
                                        ? $error->row_data
                                        : [];

                                fputcsv(
                                    $handle,
                                    [
                                        $rowData['type'] ?? null,
                                        $rowData['header'] ?? null,
                                        $error->row_number,
                                        $error->pid_sap,
                                        $error->id_ihld,
                                        $error->nama_lop,
                                        $rowData['designator'] ?? null,
                                        $rowData['qty'] ?? null,
                                        $error->error_code,
                                        $error->message,
                                    ]
                                );
                            }
                        },
                        'id_error'
                    );

                fclose($handle);
            },
            $downloadName,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ]
        );
    }

    public function dataBoq(Request $request)
    {
        $user = $request->user();
        $internalOnly = $user->role === 'admin_tif';
        $search = trim((string) $request->input('search', ''));
        $package = $request->input('package');

        /*
        |--------------------------------------------------------------------------
        | FILTER TAMBAHAN - DISAMAKAN PERSIS DENGAN DATA PID (Regular)
        |--------------------------------------------------------------------------
        | Region & Branch pakai daftar yang sama (pidRegions()), Program &
        | Status Progress dibaca dari `lops.status_progress` - BOQ
        | cuma ada di jalur Regular (pt2_boq_items terpisah), jadi tidak
        | perlu toggle Regular/PT2 seperti di Data PID.
        */
        $regions = $this->pidRegions();
        $statusOptions = ProjectStage::active()
            ->orderByRaw('sequence IS NULL, sequence ASC')
            ->orderBy('label')
            ->pluck('label', 'code')
            ->all();

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 20, 50], true)) {
            $perPage = 10;
        }

        $programs = DB::table('projects')
            ->whereNotNull('program')
            ->where('program', '!=', '')
            ->whereRaw("UPPER(TRIM(program)) <> 'PT 2'")
            ->when($internalOnly, fn ($query) => $query->where('customer_id', 1))
            ->distinct()
            ->orderBy('program')
            ->pluck('program');

        /*
        |--------------------------------------------------------------------------
        | TABLE NAME
        |--------------------------------------------------------------------------
        | Pakai nama table dari Model agar aman jika nama tabel custom.
        */
        $lopTable = (new Lop())->getTable();
        $projectTable = (new Project())->getTable();
        $packageTable = (new PackageModel())->getTable();
        $boqTable = (new BoqItem())->getTable();
        $designatorTable = (new Designator())->getTable();
        $priceTable = (new DesignatorPackagePrice())->getTable();

        /*
        |--------------------------------------------------------------------------
        | CURRENT PACKAGE PRICE
        |--------------------------------------------------------------------------
        |
        | Harga tidak menggunakan boq_items.unit_price / total_price.
        |
        | Harga selalu dihitung ulang dari:
        |
        | designator_package_price.price × boq_items.quantity_plan
        |
        | Jika tanpa sengaja ada lebih dari 1 price untuk kombinasi
        | designator + package, gunakan record id_price terakhir.
        |
        */
        $latestPriceIdSub = DB::table($priceTable)
            ->selectRaw('MAX(id_price) AS id_price')
            ->groupBy(
                'designator_id',
                'package_id'
            );

        $currentPriceSub = DB::table("{$priceTable} as dpp")
            ->joinSub(
                $latestPriceIdSub,
                'latest_price',
                function ($join) {
                    $join->on(
                        'latest_price.id_price',
                        '=',
                        'dpp.id_price'
                    );
                }
            )
            ->select([
                'dpp.designator_id',
                'dpp.package_id',
            ])
            ->selectRaw("
                CAST(
                    NULLIF(dpp.price, '')
                    AS DECIMAL(20,2)
                ) AS price
            ");

        /*
        |--------------------------------------------------------------------------
        | AGGREGATE BOQ PER LOP
        |--------------------------------------------------------------------------
        |
        | Query ini menghasilkan:
        |
        | lop_id
        | item_count
        | total_jasa
        | total_material
        |
        | Tidak mengambil seluruh boq_items ke PHP.
        |
        */
        $boqTotalsSub = DB::table("{$boqTable} as bi")
            ->join(
                "{$lopTable} as bl",
                'bl.id_lop',
                '=',
                'bi.lop_id'
            )
            ->join(
                "{$designatorTable} as d",
                'd.id_designator',
                '=',
                'bi.designator_id'
            )
            ->leftJoinSub(
                clone $currentPriceSub,
                'cp',
                function ($join) {
                    $join->on(
                        'cp.designator_id',
                        '=',
                        'bi.designator_id'
                    );

                    $join->on(
                        'cp.package_id',
                        '=',
                        'bl.package_id'
                    );
                }
            )
            ->when($internalOnly, fn ($query) => $query
                ->whereExists(fn ($parent) => $parent->selectRaw('1')->from("{$projectTable} as bp")
                    ->whereColumn('bp.id_project', 'bl.project_id')->where('bp.customer_id', 1)))
            ->tap(fn ($items) => app(AdminTifAreaScope::class)->apply($items, $user, 'bl'))
            ->select('bi.lop_id')

            ->selectRaw("
                COUNT(*) AS item_count
            ")

            ->selectRaw("
                SUM(
                    CASE
                        WHEN d.type = 'jasa'
                        THEN
                            COALESCE(bi.quantity_plan, 0)
                            *
                            COALESCE(cp.price, 0)
                        ELSE 0
                    END
                ) AS total_jasa
            ")

            ->selectRaw("
                SUM(
                    CASE
                        WHEN d.type = 'material'
                        THEN
                            COALESCE(bi.quantity_plan, 0)
                            *
                            COALESCE(cp.price, 0)
                        ELSE 0
                    END
                ) AS total_material
            ")

            ->groupBy('bi.lop_id');

        /*
        |--------------------------------------------------------------------------
        | LIST LOP
        |--------------------------------------------------------------------------
        |
        | Satu query utama.
        | Tidak eager-load boqItems seluruhnya.
        |
        */
        $lops = DB::table("{$lopTable} as l")

            ->joinSub(
                clone $boqTotalsSub,
                'bt',
                function ($join) {
                    $join->on(
                        'bt.lop_id',
                        '=',
                        'l.id_lop'
                    );
                }
            )

            ->leftJoin(
                "{$projectTable} as p",
                'p.id_project',
                '=',
                'l.project_id'
            )

            ->leftJoin(
                "{$packageTable} as pkg",
                'pkg.id_package',
                '=',
                'l.package_id'
            )
            ->when($internalOnly, fn ($query) => $query->where('p.customer_id', 1))

            ->select([
                'l.id_lop',
                'l.id_ihld',
                'l.lop_name',
                'l.package_id',
                'l.branch',
                'l.sto',
                'l.pid_sap',

                'p.pid as project_pid',
                'p.pid_sap as project_pid_sap',
                'p.project_name',
                'p.mitra_name',
                'p.customer_id',

                'pkg.package_name',

                'bt.item_count',
                'bt.total_jasa',
                'bt.total_material',
            ])

            /*
            |--------------------------------------------------------------------------
            | SEARCH
            |--------------------------------------------------------------------------
            */
            ->when(
                $search !== '',
                function ($query) use ($search) {

                    $keyword = "%{$search}%";

                    $query->where(
                        function ($q) use ($keyword) {

                            $q->where(
                                'l.lop_name',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'l.id_ihld',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'l.sto',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'l.branch',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'p.mitra_name',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'p.pid',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'p.pid_sap',
                                'like',
                                $keyword
                            )

                            ->orWhere(
                                'p.project_name',
                                'like',
                                $keyword
                            );
                        }
                    );
                }
            )

            /*
            |--------------------------------------------------------------------------
            | PACKAGE FILTER
            |--------------------------------------------------------------------------
            */
            ->when(
                !empty($package),
                function ($query) use ($package) {
                    $query->where(
                        'l.package_id',
                        $package
                    );
                }
            )

            /*
            |--------------------------------------------------------------------------
            | REGION FILTER
            |--------------------------------------------------------------------------
            | l.branch di sini sudah branch milik LOP itu sendiri (bukan
            | project parent), jadi filter langsung ke kolomnya - tidak
            | perlu whereExists subquery seperti di applyRegularPidFilters().
            */
            ->when(
                $request->filled('region'),
                function ($query) use ($request, $regions) {
                    $region = strtoupper(trim((string) $request->region));

                    if (isset($regions[$region])) {
                        $query->whereIn(
                            DB::raw('UPPER(TRIM(l.branch))'),
                            $regions[$region]
                        );
                    }
                }
            )

            /*
            |--------------------------------------------------------------------------
            | BRANCH FILTER
            |--------------------------------------------------------------------------
            */
            ->when(
                $request->filled('branch'),
                function ($query) use ($request) {
                    $branch = strtoupper(trim((string) $request->branch));

                    $query->whereRaw('UPPER(TRIM(l.branch)) = ?', [$branch]);
                }
            )

            /*
            |--------------------------------------------------------------------------
            | PROGRAM FILTER
            |--------------------------------------------------------------------------
            */
            ->when(
                $request->filled('program'),
                function ($query) use ($request) {
                    $query->where('p.program', $request->program);
                }
            )

            /*
            |--------------------------------------------------------------------------
            | STATUS PROGRESS FILTER
            |--------------------------------------------------------------------------
            */
            ->when(
                $request->filled('status_progress'),
                function ($query) use ($request) {
                    $query->where('l.status_progress', $request->status_progress);
                }
            )

            ->orderByDesc('l.id_lop')

            ->paginate($perPage)

            ->withQueryString();

        /*
        |--------------------------------------------------------------------------
        | DETAIL BOQ UNTUK MODAL
        |--------------------------------------------------------------------------
        |
        | Jangan eager-load detail seluruh database.
        |
        | Ambil boq_items hanya untuk 10 LOP pada halaman aktif.
        |
        | Jadi meskipun DB memiliki puluhan/ratusan ribu BOQ,
        | detail yang ditarik hanya milik current page.
        |
        */
        $lopIds = $lops
            ->getCollection()
            ->pluck('id_lop')
            ->filter()
            ->values();

        $boqItemsByLop = collect();

        if ($lopIds->isNotEmpty()) {

            $detailRows = DB::table("{$boqTable} as bi")

                ->join(
                    "{$lopTable} as l",
                    'l.id_lop',
                    '=',
                    'bi.lop_id'
                )

                ->join(
                    "{$designatorTable} as d",
                    'd.id_designator',
                    '=',
                    'bi.designator_id'
                )

                ->leftJoinSub(
                    clone $currentPriceSub,
                    'cp',
                    function ($join) {

                        $join->on(
                            'cp.designator_id',
                            '=',
                            'bi.designator_id'
                        );

                        $join->on(
                            'cp.package_id',
                            '=',
                            'l.package_id'
                        );
                    }
                )

                ->whereIn(
                    'bi.lop_id',
                    $lopIds
                )

                ->select([
                    'bi.id_boq',
                    'bi.lop_id',
                    'bi.designator_id',

                    'd.designator',
                    'd.type',
                    'd.item_name',
                    'd.unit',

                    'bi.quantity_plan',
                    'bi.quantity_actual',
                ])

                ->selectRaw("
                    COALESCE(cp.price, 0)
                    AS unit_price
                ")

                ->selectRaw("
                    (
                        COALESCE(bi.quantity_plan, 0)
                        *
                        COALESCE(cp.price, 0)
                    ) AS total_price
                ")

                ->orderBy('bi.lop_id')
                ->orderBy('d.type')
                ->orderBy('d.designator')

                ->get();

            $boqItemsByLop = $detailRows
                ->groupBy('lop_id');
        }

        /*
        |--------------------------------------------------------------------------
        | GLOBAL SUMMARY
        |--------------------------------------------------------------------------
        |
        | Gunakan aggregate SQL yang sama.
        | Tidak load seluruh boq_items.
        |
        */
        $summary = DB::query()
            ->fromSub(
                clone $boqTotalsSub,
                'bt'
            )
            ->selectRaw("
                COUNT(*) AS total_lop_boq,

                COALESCE(
                    SUM(bt.total_jasa),
                    0
                ) AS total_jasa,

                COALESCE(
                    SUM(bt.total_material),
                    0
                ) AS total_material,

                COALESCE(
                    SUM(
                        bt.total_jasa
                        +
                        bt.total_material
                    ),
                    0
                ) AS total_boq
            ")
            ->first();

        $totalLopBoq =
            (int) ($summary->total_lop_boq ?? 0);

        $totalJasaValue =
            (float) ($summary->total_jasa ?? 0);

        $totalMaterialValue =
            (float) ($summary->total_material ?? 0);

        $totalBoqValue =
            (float) ($summary->total_boq ?? 0);

        /*
        |--------------------------------------------------------------------------
        | ASSIGNMENT SUMMARY
        |--------------------------------------------------------------------------
        |
        | Hitung dalam 1 query.
        |
        */
        $assignmentStats = DB::table("{$lopTable} as l")
            ->when($internalOnly, fn ($query) => $query
                ->whereExists(fn ($parent) => $parent->selectRaw('1')->from("{$projectTable} as ap")
                    ->whereColumn('ap.id_project', 'l.project_id')->where('ap.customer_id', 1)))
            ->tap(fn ($items) => app(AdminTifAreaScope::class)->apply($items, $user, 'l'))

            ->leftJoin(
                'pro_assign as pa',
                'pa.project_id',
                '=',
                'l.project_id'
            )

            ->whereExists(
                function ($query) use ($boqTable) {

                    $query
                        ->selectRaw('1')
                        ->from("{$boqTable} as bi")
                        ->whereColumn(
                            'bi.lop_id',
                            'l.id_lop'
                        );
                }
            )

            ->selectRaw("
                COUNT(
                    DISTINCT CASE
                        WHEN pa.project_id IS NOT NULL
                        THEN l.id_lop
                    END
                ) AS sudah_assign
            ")

            ->selectRaw("
                COUNT(
                    DISTINCT CASE
                        WHEN pa.project_id IS NULL
                        THEN l.id_lop
                    END
                ) AS belum_assign
            ")

            ->first();

        $sudahAssign =
            (int) ($assignmentStats->sudah_assign ?? 0);

        $belumAssign =
            (int) ($assignmentStats->belum_assign ?? 0);

        /*
        |--------------------------------------------------------------------------
        | PACKAGE FILTER OPTIONS
        |--------------------------------------------------------------------------
        */
        $packages = PackageModel::query()
            ->when($internalOnly, fn ($query) => $query->where('customer_id', 1))
            ->orderBy('package_name')
            ->get([
                'id_package',
                'package_name',
            ]);

        /*
        |--------------------------------------------------------------------------
        | DESIGNATOR CATALOG (untuk dropdown tambah item)
        |--------------------------------------------------------------------------
        */
        $defaultCustomerId = Customer::defaultId();
        $designators = Designator::query()
            ->whereIn('customer_id', $lops->getCollection()->map(fn ($lop) => $lop->customer_id ?? $defaultCustomerId)->unique())
            ->orderBy('type')
            ->orderBy('designator')
            ->get(['id_designator', 'customer_id', 'designator', 'item_name', 'unit'])
            ->map(fn (Designator $designator) => [
                'id' => $designator->getKey(),
                'customerId' => $designator->customer_id,
                'label' => "{$designator->designator} — {$designator->item_name} ({$designator->unit})",
            ]);

        return view(
            'admin.import.data-boq',
            compact(
                'lops',
                'boqItemsByLop',

                'packages',
                'search',
                'package',

                'regions',
                'programs',

                'totalLopBoq',

                'totalJasaValue',
                'totalMaterialValue',
                'totalBoqValue',

                'sudahAssign',
                'belumAssign',

                'designators',
                'defaultCustomerId',
                'statusOptions'
            )
        );
    }

    public function addDataBoqItem(Request $request, AdminTifAreaScope $locations, Pt3PreparationWorkflow $workflow)
    {
        $lopId = $request->integer('lop_id');
        $redirect = back()->with('reopen_lop', $lopId);
        $actor = $request->user();

        try {
            $data = $request->validate([
                'lop_id' => 'required|integer|min:1',
                'designator_id' => 'required|integer|min:1',
                'quantity_plan' => 'required|integer|min:0|max:2147483647',
            ], ['quantity_plan.integer' => 'Qty Plan harus berupa bilangan bulat.']);

            DB::transaction(function () use ($actor, $data, $lopId, $locations, $workflow): void {
                // Samakan urutan penguncian dengan perubahan Preparation dan hard delete BOQ.
                if (app(DatabaseSchemaInspector::class)->hasTable('pt3_preparations')) {
                    Pt3Preparation::where('lop_id', $lopId)->lockForUpdate()->first();
                }
                $target = DB::table('lops as l')->join('projects as p', 'p.id_project', '=', 'l.project_id')
                    ->where('l.id_lop', $lopId)
                    ->when($actor->role === 'admin_tif', fn ($query) => $query->where('p.customer_id', 1));
                $locations->apply($target, $actor, 'l');
                $lop = $target->lockForUpdate()->first(['l.project_id', 'p.customer_id']);
                abort_unless($lop, 404);

                $customerId = $lop->customer_id ?? Customer::defaultId();
                $designator = Designator::where('customer_id', $customerId)->find($data['designator_id']);
                if (! $designator || ! $customerId) {
                    throw ValidationException::withMessages(['designator_id' => 'Pilih Designator milik customer LOP ini.']);
                }
                if (DB::table('boq_items')->where('lop_id', $lopId)
                    ->where(fn ($items) => $items->where('designator_id', $designator->getKey())
                        ->orWhere('designator', $designator->designator))->exists()) {
                    throw ValidationException::withMessages(['designator_id' => 'Designator ini sudah ada di BOQ LOP tersebut.']);
                }

                BoqItem::create([
                    'project_id' => $lop->project_id,
                    'lop_id' => $lopId,
                    'designator_id' => $designator->getKey(),
                    'designator' => $designator->designator,
                    'item_name' => $designator->item_name ?? $designator->designator,
                    'unit' => $designator->unit,
                    'quantity_plan' => $data['quantity_plan'],
                    'quantity_actual' => 0,
                ]);
                $workflow->queueReadyLops([$lopId], $actor->getKey());
            }, 3);
        } catch (ValidationException $error) {
            return $redirect->with('boq_item_error', $error->getMessage());
        } catch (UniqueConstraintViolationException) {
            return $redirect->with('boq_item_error', 'Designator ini sudah ada di BOQ LOP tersebut.');
        }

        return $redirect->with('boq_item_success', 'Item Designator berhasil ditambahkan.');
    }

    /**
     * Export Data BOQ ke Excel, mengikuti filter yang sama dengan dataBoq()
     * (search, package, region, branch, program, status progress) - polanya
     * disamakan persis dengan exportPid() di atas.
     *
     * Beda dengan dataBoq() yang menampilkan agregat per LOP (buat tabel +
     * modal detail per halaman), export ini menghasilkan baris per ITEM BOQ
     * (satu baris = satu designator di satu LOP) supaya hasil Excel-nya
     * langsung bisa dipakai/diolah lebih lanjut, dan mencakup SELURUH data
     * yang cocok dengan filter - bukan cuma halaman yang sedang aktif.
     */
    public function exportBoq(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $package = $request->input('package');
        $regions = $this->pidRegions();

        $lopTable = (new Lop())->getTable();
        $projectTable = (new Project())->getTable();
        $packageTable = (new PackageModel())->getTable();
        $boqTable = (new BoqItem())->getTable();
        $designatorTable = (new Designator())->getTable();
        $priceTable = (new DesignatorPackagePrice())->getTable();

        /*
        |----------------------------------------------------------------
        | HARGA PACKAGE TERBARU
        |----------------------------------------------------------------
        | Sama persis dengan currentPriceSub di dataBoq() - harga TIDAK
        | diambil dari boq_items, tapi dihitung ulang dari harga package
        | terbaru per kombinasi designator + package.
        */
        $latestPriceIdSub = DB::table($priceTable)
            ->selectRaw('MAX(id_price) AS id_price')
            ->groupBy('designator_id', 'package_id');

        $currentPriceSub = DB::table("{$priceTable} as dpp")
            ->joinSub($latestPriceIdSub, 'latest_price', function ($join) {
                $join->on('latest_price.id_price', '=', 'dpp.id_price');
            })
            ->select(['dpp.designator_id', 'dpp.package_id'])
            ->selectRaw("CAST(NULLIF(dpp.price, '') AS DECIMAL(20,2)) AS price");

        $rows = DB::table("{$boqTable} as bi")
            ->join("{$lopTable} as l", 'l.id_lop', '=', 'bi.lop_id')
            ->join("{$designatorTable} as d", 'd.id_designator', '=', 'bi.designator_id')
            ->leftJoin("{$projectTable} as p", 'p.id_project', '=', 'l.project_id')
            ->when($request->user()->role === 'admin_tif', fn ($query) => $query->where('p.customer_id', 1))
            ->tap(fn ($items) => app(AdminTifAreaScope::class)->apply($items, $request->user(), 'l'))
            ->leftJoin("{$packageTable} as pkg", 'pkg.id_package', '=', 'l.package_id')
            ->leftJoinSub(clone $currentPriceSub, 'cp', function ($join) {
                $join->on('cp.designator_id', '=', 'bi.designator_id');
                $join->on('cp.package_id', '=', 'l.package_id');
            })
            /*
            |------------------------------------------------------------
            | FILTER - HARUS SAMA PERSIS DENGAN dataBoq() supaya jumlah
            | baris hasil export konsisten dengan yang dilihat user di
            | tabel sebelum klik Download Excel.
            |------------------------------------------------------------
            */
            ->when($search !== '', function ($query) use ($search) {
                $keyword = "%{$search}%";
                $query->where(function ($q) use ($keyword) {
                    $q->where('l.lop_name', 'like', $keyword)
                        ->orWhere('l.id_ihld', 'like', $keyword)
                        ->orWhere('l.sto', 'like', $keyword)
                        ->orWhere('l.branch', 'like', $keyword)
                        ->orWhere('p.mitra_name', 'like', $keyword)
                        ->orWhere('p.pid', 'like', $keyword)
                        ->orWhere('p.pid_sap', 'like', $keyword)
                        ->orWhere('p.project_name', 'like', $keyword);
                });
            })
            ->when(!empty($package), function ($query) use ($package) {
                $query->where('l.package_id', $package);
            })
            ->when($request->filled('region'), function ($query) use ($request, $regions) {
                $region = strtoupper(trim((string) $request->region));

                if (isset($regions[$region])) {
                    $query->whereIn(DB::raw('UPPER(TRIM(l.branch))'), $regions[$region]);
                }
            })
            ->when($request->filled('branch'), function ($query) use ($request) {
                $branch = strtoupper(trim((string) $request->branch));

                $query->whereRaw('UPPER(TRIM(l.branch)) = ?', [$branch]);
            })
            ->when($request->filled('program'), function ($query) use ($request) {
                $query->where('p.program', $request->program);
            })
            ->when($request->filled('status_progress'), function ($query) use ($request) {
                $query->where('l.status_progress', $request->status_progress);
            })
            ->select([
                'p.pid',
                'p.pid_sap as project_pid_sap',
                'p.project_name',
                'p.mitra_name',
                'l.id_ihld',
                'l.lop_name',
                'l.pid_sap as lop_pid_sap',
                'l.branch',
                'l.sto',
                'pkg.package_name',
                'd.designator',
                'd.type',
                'd.item_name',
                'd.unit',
                'bi.quantity_plan',
                'bi.quantity_actual',
            ])
            ->selectRaw('COALESCE(cp.price, 0) AS unit_price')
            ->selectRaw('(COALESCE(bi.quantity_plan, 0) * COALESCE(cp.price, 0)) AS total_price')
            ->orderBy('l.id_lop')
            ->orderBy('d.type')
            ->orderBy('d.designator')
            ->cursor();

        $headers = [
            'PID', 'PID SAP Project', 'Nama Project', 'Mitra',
            'ID IHLD', 'Nama LOP', 'PID SAP LOP', 'Branch', 'STO', 'Package',
            'Designator', 'Tipe', 'Nama Item', 'Satuan',
            'Qty Plan', 'Qty Actual', 'Harga Satuan', 'Total Harga',
        ];

        $cells = $rows->map(fn ($row) => [
            $row->pid ?? '-',
            $row->project_pid_sap ?? '-',
            $row->project_name ?? '-',
            $row->mitra_name ?? '-',
            $row->id_ihld ?? '-',
            $row->lop_name ?? '-',
            $row->lop_pid_sap ?? '-',
            $row->branch ?? '-',
            $row->sto ?? '-',
            $row->package_name ?? '-',
            $row->designator ?? '-',
            $row->type === 'jasa' ? 'Jasa' : ($row->type === 'material' ? 'Material' : ($row->type ?? '-')),
            $row->item_name ?? '-',
            $row->unit ?? '-',
            (float) $row->quantity_plan,
            (float) $row->quantity_actual,
            (float) $row->unit_price,
            (float) $row->total_price,
        ]);

        $path = app(BoqWorkbookExport::class)->write($headers, $cells);
        $fileName = 'data-boq-' . now()->format('Y-m-d_His') . '.xlsx';

        return response()->download($path, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function downloadPidTemplate(Request $request)
    {
        $category = $request->query('project_type', 'pt2');
        abort_unless(in_array($category, ImportProcess::PT2_CATEGORIES, true)
            && isset($this->importCategories($request)[$category]), 403);

        $filename = $category === 'pt2_untsel' ? 'template-id-ihld-pt2-untsel.xlsx' : 'template-id-ihld-pt2.xlsx';

        return \App\Services\Imports\IhldWorkbook::download($filename);
    }

    public function downloadBoqTemplate()
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('PAKET 5');

        $sheet->setCellValue('A1', 'DESIGNATOR');
        $sheet->setCellValue('B1', 'ID_IHLD_001');
        $sheet->setCellValue('C1', 'ID_IHLD_002');
        $sheet->setCellValue('D1', 'ID_IHLD_003');

        $designators = Designator::query()
            ->forCustomer($this->defaultCustomerId())
            ->whereNotNull('pair_code')
            ->select('pair_code')
            ->distinct()
            ->orderBy('pair_code')
            ->get();

        $row = 2;

        foreach ($designators as $designator) {
            $sheet->setCellValue("A{$row}", $designator->pair_code);
            $sheet->setCellValue("B{$row}", 0);
            $sheet->setCellValue("C{$row}", 0);
            $sheet->setCellValue("D{$row}", 0);
            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(18);
        $sheet->getColumnDimension('D')->setWidth(18);

        $sheet->freezePane('B2');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $fileName = 'template_import_boq.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    //HELPER PID
    private function defaultCustomerId(): ?int
    {
        return DB::table('customers')
            ->where('customer_code', 'TIF')
            ->value('id_customer');
    }

    private function cleanValue($value)
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function cleanDecimal($value)
    {
        $value = $this->cleanValue($value);

        if ($value === null) {
            return null;
        }

        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? $value : null;
    }


    //HELPER LOP
    private function cleanNumber($value)
    {
        $value = $this->cleanValue($value);

        if ($value === null) {
            return 0;
        }

        $value = str_replace(['.', ','], ['', '.'], $value);

        return is_numeric($value) ? $value : 0;
    }

    private function cleanDate($value)
    {
        $value = $this->cleanValue($value);

        if ($value === null) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Exception $e) {
            return null;
        }
    }
}
