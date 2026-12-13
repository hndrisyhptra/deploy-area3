<?php

namespace App\Services\Imports;

use App\Models\IhldLocation;
use App\Models\ImportLog;
use App\Models\ImportProcess;
use App\Models\ImportProcessError;
use App\Models\Lop;
use App\Models\LopIhldMetadata;
use App\Models\LopStageHistory;
use App\Models\Package;
use App\Models\Project;
use App\Models\Pt2Lop;
use App\Models\Pt2Project;
use App\Models\Pt3Preparation;
use App\Services\AdminTifAreaScope;
use App\Services\DatabaseSchemaInspector;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Throwable;

class PidImportService
{
    private const CHUNK_SIZE = 500;

    /**
     * Proses satu file PID berdasarkan record import_processes.
     *
     * Method ini TIDAK bergantung pada Request / Session / Auth.
     * Nanti Job cukup memanggil method ini.
     */
    public function process(ImportProcess $import): array
    {
        if ($import->import_type !== ImportProcess::TYPE_PID) {
            throw new RuntimeException('Import process bukan tipe PID.');
        }

        $isPt2 = in_array($import->project_type, ['pt2', 'pt2_untsel'], true);
        $byIhld = $import->project_type === 'pt2_untsel'
            || (($isPt2 || $import->project_type === 'internal') && data_get($import->summary, 'options.identity') === 'ihld');
        $uploader = $import->uploader;
        $adminTif = $uploader?->role === 'admin_tif';
        $adminArea = $adminTif ? $uploader->ihldAreaCode() : null;
        if ($adminTif && ($adminArea === null || ! $byIhld || $import->project_type !== 'internal')) {
            return $this->failValidation($import, 'Impor Admin TIF memerlukan Area dan kategori PT3.');
        }
        $scoped = $uploader?->location_scope !== null;
        $locationScope = app(AdminTifAreaScope::class);
        $allowedLocationIds = $adminTif || $scoped ? IhldLocation::forUser($uploader)->pluck('id')->flip() : collect();
        $allowedLegacyBranches = match (true) {
            $scoped => $locationScope->unambiguousBranches($locationScope->selection($uploader))->pluck('branch')->flip(),
            $adminTif => $locationScope->legacyBranches($adminArea)->pluck('branch')->flip(),
            default => collect(),
        };
        // PT 3 (dulu label "TIF / Regular", project_type = internal) pakai aturan
        // input lebih longgar: minimal 2 dari 3 field (PID SAP, ID IHLD, Nama LOP)
        // wajib terisi -- BUKAN pid_sap & nama_lop selalu wajib seperti sebelumnya.
        // Exbis (external) TETAP pakai aturan lama (pid_sap & nama_lop wajib).
        // Lihat ANALISA_REFACTOR_PERSIAPAN.md Section BK.
        $relaxedRequiredFields = $import->project_type === 'internal';
        $customerId = $isPt2 ? 1 : $import->customer_id;

        if (!$isPt2 && !$customerId) {
            return $this->failValidation(
                $import,
                'Customer wajib tersedia untuk import PID Regular/External.'
            );
        }

        $disk = $import->disk ?: 'local';

        if (!Storage::disk($disk)->exists($import->stored_file_path)) {
            throw new RuntimeException(
                'File import tidak ditemukan: ' . $import->stored_file_path
            );
        }

        $filePath = Storage::disk($disk)->path($import->stored_file_path);

        $counters = [
            'project_created' => 0,
            'project_updated' => 0,
            'lop_created' => 0,
            'lop_updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'valid_rows' => 0,
            'invalid_rows' => 0,
        ];

        // Tracker tetap hidup lintas chunk supaya duplicate dalam file tetap terdeteksi.
        $seenKeys = [];

        try {
            $import->update([
                'status' => ImportProcess::STATUS_PROCESSING,
                'current_stage' => 'Membaca informasi spreadsheet',
                'progress' => 2,
                'error_message' => null,
                'started_at' => $import->started_at ?: now(),
                'finished_at' => null,
            ]);

            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);

            // Tidak perlu load seluruh workbook untuk mengetahui dimensi worksheet.
            $worksheetInfo = $reader->listWorksheetInfo($filePath);
            $activeInfo = $worksheetInfo[0] ?? null;

            if (!$activeInfo) {
                return $this->failValidation(
                    $import,
                    'Spreadsheet tidak memiliki worksheet yang dapat dibaca.'
                );
            }
            $reader->setLoadSheetsOnly($activeInfo['worksheetName']);

            $highestRow = (int) ($activeInfo['totalRows'] ?? 0);
            $highestColumn = (string) ($activeInfo['lastColumnLetter'] ?? 'A');
            $totalRows = max($highestRow - 1, 0);

            $import->update([
                'total_rows' => $totalRows,
                'current_stage' => 'Validasi header',
                'progress' => 5,
            ]);

            if ($highestRow < 2) {
                return $this->failValidation(
                    $import,
                    'Spreadsheet tidak memiliki data untuk diimport.'
                );
            }

            $headers = $this->readHeaders(
                $reader,
                $filePath,
                $highestColumn
            );
            $profileColumns = $byIhld ? IhldWorkbook::projectColumns($headers) : null;
            $workbook = null;

            // id_ihld wajib untuk PT2 (kunci dedup 1 PID = banyak LOP per IHLD).
            // PT3/internal: minimal 2 dari 3 kolom (pid_sap, id_ihld, nama_lop) wajib
            // ADA di header file -- validasi isi per-baris (minimal 2 dari 3 TERISI)
            // dilakukan di parseRow(). Exbis/external: pid_sap & nama_lop tetap wajib
            // (dikonfirmasi pemilik project, lihat ANALISA_REFACTOR_PERSIAPAN.md J.1 & BK).
            $trioHeaders = ['pid_sap', 'id_ihld', 'nama_lop'];

            if ($profileColumns !== null) {
                $headers = $profileColumns;
                $missingColumns = array_diff(array_values(IhldWorkbook::HEADERS), $headers);
                $missingHeaders = array_keys(array_intersect(IhldWorkbook::HEADERS, $missingColumns));
                if (count(array_unique($headers)) !== count($headers)) {
                    return $this->failValidation($import, 'Ada nama kolom IHLD yang muncul lebih dari sekali.');
                }
                if ($missingHeaders === []) {
                    if (! app(DatabaseSchemaInspector::class)->hasTables(['ihld_locations', 'lop_ihld_metadata'])) {
                        return $this->failValidation($import, 'Master wilayah dan tabel metadata untuk template IHLD belum tersedia.');
                    }
                    $workbook = new IhldWorkbook;
                }
            } elseif ($byIhld) {
                $missingHeaders = array_values(array_diff(['id_ihld', 'nama_lop', 'branch'], array_values($headers)));
            } elseif ($isPt2) {
                $missingHeaders = array_values(
                    array_diff($trioHeaders, array_values($headers))
                );
            } elseif ($relaxedRequiredFields) {
                $presentTrioHeaders = array_values(
                    array_intersect($trioHeaders, array_values($headers))
                );
                $missingHeaders = count($presentTrioHeaders) < 2
                    ? array_values(array_diff($trioHeaders, $presentTrioHeaders))
                    : [];
            } else {
                $missingHeaders = array_values(
                    array_diff(['pid_sap', 'nama_lop'], array_values($headers))
                );
            }

            if (!empty($missingHeaders)) {
                ImportProcessError::create([
                    'import_process_id' => $import->id_import,
                    'error_code' => 'missing_headers',
                    'message' => 'Header wajib tidak ditemukan: ' . implode(', ', $missingHeaders),
                    'row_data' => [
                        'missing_headers' => $missingHeaders,
                    ],
                ]);

                return $this->failValidation(
                    $import,
                    'Header wajib tidak ditemukan: ' . implode(', ', $missingHeaders)
                );
            }

            $filter = new PidChunkReadFilter();
            if ($workbook) {
                $filter->setColumns(array_keys($headers));
            }
            $reader->setReadFilter($filter);

            for ($startRow = 2; $startRow <= $highestRow; $startRow += self::CHUNK_SIZE) {
                $endRow = min(
                    $startRow + self::CHUNK_SIZE - 1,
                    $highestRow
                );

                $filter->setRows($startRow, self::CHUNK_SIZE);

                $spreadsheet = $reader->load($filePath);
                $sheet = $spreadsheet->getActiveSheet();

                $validChunkRows = [];
                $errorsToInsert = [];

                for ($rowNumber = $startRow; $rowNumber <= $endRow; $rowNumber++) {
                    $rawRow = [];

                    foreach ($headers as $columnLetter => $headerName) {
                        $rawRow[$headerName] = $sheet
                            ->getCell($columnLetter . $rowNumber)
                            ->getValue();
                    }

                    // Abaikan row yang benar-benar kosong.
                    if ($this->isEmptyRow($rawRow)) {
                        continue;
                    }

                    if ($workbook) {
                        [$mapped, $metadata, $mappingErrors] = $workbook->decode($rawRow, $isPt2);
                    } else {
                        $mapped = $rawRow;
                        $metadata = null;
                        $mappingErrors = [];
                    }
                    $parsed = $mappingErrors === []
                        ? $this->parseRow($mapped, $rowNumber, $isPt2, $relaxedRequiredFields, $seenKeys, $byIhld)
                        : ['row' => $mapped, 'errors' => $mappingErrors, 'error_code' => 'invalid_ihld_data'];
                    $parsed['row']['ihld_metadata'] = $metadata;
                    if (($adminTif || $scoped) && $parsed['errors'] === []) {
                        $allowed = $metadata
                            ? $allowedLocationIds->has($metadata['ihld_location_id'])
                            : $allowedLegacyBranches->has(IhldLocation::branchKey($parsed['row']['branch'] ?? null));
                        if (! $allowed) {
                            $parsed['errors'][] = 'Wilayah LOP berada di luar cakupan akun pengimpor.';
                            $parsed['error_code'] = 'ihld_area_mismatch';
                        }
                    }

                    if (!empty($parsed['errors'])) {
                        $counters['invalid_rows']++;
                        $counters['skipped']++;

                        $errorsToInsert[] = [
                            'import_process_id' => $import->id_import,
                            'row_number' => $rowNumber,
                            'pid_sap' => $parsed['row']['pid_sap'] ?? null,
                            'id_ihld' => $parsed['row']['id_ihld'] ?? null,
                            'nama_lop' => $parsed['row']['nama_lop'] ?? null,
                            'error_code' => $parsed['error_code'] ?? 'invalid_data',
                            'message' => implode(', ', $parsed['errors']),
                            'row_data' => json_encode(
                                $this->jsonSafeRow($rawRow),
                                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                            ),
                            'created_at' => now(),
                        ];

                        continue;
                    }

                    $counters['valid_rows']++;
                    $validChunkRows[] = $parsed['row'];
                }

                if (!empty($errorsToInsert)) {
                    DB::table('import_processes_errors')->insert($errorsToInsert);
                }

                if ($validChunkRows !== [] && $byIhld) {
                    $results = $isPt2
                        ? $this->persistPt2IhldChunk($validChunkRows, $import)
                        : $this->persistIhldChunk($validChunkRows, $import);
                    foreach ($results as $key => $count) {
                        $counters[$key] += $count;
                    }
                } elseif (!empty($validChunkRows)) {
                    DB::transaction(function () use (
                        $validChunkRows,
                        $isPt2,
                        $customerId,
                        &$counters
                    ) {
                        $this->persistChunk(
                            $validChunkRows,
                            $isPt2,
                            (int) $customerId,
                            $counters
                        );
                    }, 3);
                }

                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet, $sheet);

                $processedRows = min($endRow - 1, $totalRows);

                // Sisakan 5% terakhir untuk finalizing.
                $progress = $totalRows > 0
                    ? min(95, 10 + (int) floor(($processedRows / $totalRows) * 85))
                    : 95;

                $this->updateImportProgress(
                    $import,
                    $counters,
                    $processedRows,
                    $progress,
                    "Memproses row {$processedRows} / {$totalRows}",
                    $byIhld,
                );

                // Bersihkan cycle/unused objects dari PhpSpreadsheet per chunk.
                if (function_exists('gc_collect_cycles')) {
                    gc_collect_cycles();
                }
            }

            $import->update([
                'current_stage' => 'Finalisasi hasil import',
                'progress' => 98,
            ]);

            $summary = [
                'project_created' => $counters['project_created'],
                'project_updated' => $counters['project_updated'],
                'lop_created' => $counters['lop_created'],
                'lop_updated' => $counters['lop_updated'],
                'unchanged' => $counters['unchanged'],
                'skipped' => $counters['skipped'],
            ];
            if ($byIhld) {
                $summary['options'] = ['identity' => 'ihld'];
            }

            $totalCreated = $counters['lop_created'] + ($byIhld ? 0 : $counters['project_created']);
            $totalUpdated = $counters['lop_updated'] + ($byIhld ? 0 : $counters['project_updated']);

            $import->update([
                'status' => ImportProcess::STATUS_COMPLETED,
                'current_stage' => $byIhld ? 'Import ID IHLD selesai' : 'Import PID selesai',
                'progress' => 100,
                'processed_rows' => $totalRows,
                'valid_rows' => $counters['valid_rows'],
                'invalid_rows' => $counters['invalid_rows'],
                'created_count' => $totalCreated,
                'updated_count' => $totalUpdated,
                'unchanged_count' => $counters['unchanged'],
                'skipped_count' => $counters['skipped'],
                'summary' => $summary,
                'error_message' => null,
                'finished_at' => now(),
            ]);

            // Pertahankan tabel history existing untuk kompatibilitas halaman lama.
            ImportLog::create([
                'type' => 'pid',
                'file_name' => $import->original_file_name,
                'uploaded_by' => $import->uploaded_by,
                'total_rows' => $totalRows,
                'imported' => $totalCreated,
                'updated' => $totalUpdated,
                'skipped' => $counters['skipped'],
                'status' => 'success',
            ]);

            return [
                'success' => true,
                'status' => 'completed',
                'total_rows' => $totalRows,
                'valid_rows' => $counters['valid_rows'],
                'invalid_rows' => $counters['invalid_rows'],
                'created_count' => $totalCreated,
                'updated_count' => $totalUpdated,
                'unchanged_count' => $counters['unchanged'],
                'skipped_count' => $counters['skipped'],
                'summary' => $summary,
            ];
        } catch (Throwable $e) {
            Log::error('PidImportService gagal', [
                'id_import' => $import->id_import,
                'file' => $import->original_file_name,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $import->update([
                'status' => ImportProcess::STATUS_FAILED,
                'current_stage' => 'Import PID gagal',
                'error_message' => mb_substr($e->getMessage(), 0, 65000),
                'finished_at' => now(),
            ]);

            throw $e;
        }
    }

    private function persistIhldChunk(array $rows, ImportProcess $import): array
    {
        return DB::transaction(function () use ($rows, $import): array {
            // All three categories share one import lock and one IHLD namespace.
            $this->lockIhldImports();
            $ids = array_column($rows, 'id_ihld');
            $registered = Pt3Preparation::whereIn('ihld_key', $ids)->pluck('ihld_key')->flip();
            $legacy = DB::table('lops')->whereIn($this->ihldColumn('lops'), $ids)->pluck('id_ihld')
                ->map(fn ($id) => Pt3Preparation::districtKey($id))->flip();
            $otherCategory = DB::table('pt2_lops')->whereIn($this->ihldColumn('pt2_lops'), $ids)->pluck('id_ihld')
                ->map(fn ($id) => Pt3Preparation::districtKey($id))->flip();
            $counters = ['project_created' => 0, 'lop_created' => 0, 'unchanged' => 0, 'skipped' => 0, 'invalid_rows' => 0, 'valid_rows' => 0];
            $registrations = [];
            $newLops = [];
            $metadataByProject = [];
            $metadataRows = [];
            $historyRows = [];
            $errors = [];
            $now = now();

            foreach ($rows as $row) {
                $id = $row['id_ihld'];
                if ($registered->has($id)) {
                    $counters['unchanged']++;
                    continue;
                }
                if ($legacy->has($id) || $otherCategory->has($id)) {
                    $counters['skipped']++;
                    $counters['invalid_rows']++;
                    $counters['valid_rows']--;
                    $errors[] = [
                        'import_process_id' => $import->getKey(),
                        'row_number' => $row['row'],
                        'id_ihld' => $id,
                        'nama_lop' => $row['nama_lop'],
                        'error_code' => $otherCategory->has($id) ? 'ihld_category_conflict' : 'ihld_already_in_legacy',
                        'message' => $otherCategory->has($id)
                            ? 'ID IHLD sudah terdaftar pada PT2 atau PT2 UNTSEL.'
                            : 'ID IHLD sudah dipakai oleh LOP lama. Periksa data existing sebelum memindahkannya ke alur baru.',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    continue;
                }

                $project = Project::create($this->newRegularProjectPayload($row, (int) $import->customer_id));
                $projectId = $project->getKey();
                $attributes = $this->nonBlankPayload([
                    'project_id' => $projectId,
                    'id_ihld' => $id,
                    'lop_name' => $row['nama_lop'],
                    'program_sap' => $row['program'],
                    'branch' => $row['branch'],
                    'sto' => $row['sto'],
                    'mitra_name' => $row['mitra_name'],
                    'tematik' => $row['tematik'],
                    'batch' => $row['batch'],
                    'start_tgl' => $row['start_tgl'],
                    'no_sp' => $row['no_sp'],
                    'tgl_sp' => $row['tgl_sp'],
                    'tgl_toc' => $row['tgl_toc'],
                    'status_progress' => 'inisiasi',
                    'mapping_status' => 'auto_matched',
                ]) + ['created_at' => $now, 'updated_at' => $now];
                $newLops[implode('|', array_keys($attributes))][] = $attributes;
                $registrations[$projectId] = [
                    'project_id' => $projectId,
                    'ihld_key' => $id,
                    'district' => $row['branch'],
                    'prepared_by' => $import->uploaded_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if ($row['ihld_metadata']) {
                    $metadataByProject[$projectId] = $row['ihld_metadata'];
                }
                $counters['project_created']++;
                $counters['lop_created']++;
            }

            foreach ($newLops as $group) {
                foreach (array_chunk($group, 100) as $chunk) {
                    Lop::insert($chunk);
                }
            }

            if ($registrations !== []) {
                $lopIds = DB::table('lops')->whereIntegerInRaw('project_id', array_keys($registrations))
                    ->pluck('id_lop', 'project_id');
                foreach ($registrations as $projectId => &$registration) {
                    $lopId = $lopIds->get($projectId);
                    if ($lopId === null) {
                        throw new RuntimeException('LOP hasil impor ID IHLD tidak ditemukan.');
                    }
                    $registration['lop_id'] = $lopId;
                    $historyRows[] = [
                        'lop_id' => $lopId,
                        'stage_code' => 'inisiasi',
                        'entered_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if (isset($metadataByProject[$projectId])) {
                        $metadataRows[] = ['lop_id' => $lopId] + $metadataByProject[$projectId];
                    }
                }
                unset($registration);
            }

            // Bulk insert does not run the Lop::created history hook.
            foreach (array_chunk($historyRows, 100) as $chunk) {
                LopStageHistory::insert($chunk);
            }
            foreach (array_chunk($registrations, 100) as $chunk) {
                Pt3Preparation::insert($chunk);
            }
            foreach (array_chunk($metadataRows, 100) as $chunk) {
                LopIhldMetadata::insert($chunk);
            }
            foreach (array_chunk($errors, 100) as $chunk) {
                ImportProcessError::insert($chunk);
            }

            return $counters;
        }, 3);
    }

    private function persistPt2IhldChunk(array $rows, ImportProcess $import): array
    {
        $program = $import->project_type === 'pt2_untsel' ? Pt2Project::PROGRAM_UNTSEL : 'PT 2';

        return DB::transaction(function () use ($rows, $import, $program): array {
            $this->lockIhldImports();
            $ids = array_column($rows, 'id_ihld');
            $existing = DB::table('pt2_lops as l')
                ->join('pt2_projects as p', 'p.id_pt2_project', '=', 'l.pt2_project_id')
                ->whereIn('l.'.$this->ihldColumn('pt2_lops'), $ids)
                ->get(['l.id_ihld', 'p.program'])
                ->groupBy(fn ($row) => $this->key($row->id_ihld));
            $pt3 = DB::table('lops')->whereIn($this->ihldColumn('lops'), $ids)->pluck('id_ihld')
                ->map(fn ($id) => $this->key($id))->flip();
            $counters = ['project_created' => 0, 'lop_created' => 0, 'unchanged' => 0, 'skipped' => 0, 'invalid_rows' => 0, 'valid_rows' => 0];
            $newLops = [];
            $metadataByProject = [];
            $errors = [];
            $now = now();

            foreach ($rows as $row) {
                $key = $this->key($row['id_ihld']);
                $matches = $existing->get($key, collect());
                if ($matches->isNotEmpty() || $pt3->has($key)) {
                    $legacyProgram = preg_replace('/\s+/', '', mb_strtoupper((string) $matches->first()?->program));
                    $matchesCategory = ($legacyProgram === 'PT2UNTSEL') === ($program === Pt2Project::PROGRAM_UNTSEL);
                    if (! $pt3->has($key) && $matches->count() === 1 && $matchesCategory) {
                        $counters['unchanged']++;
                        continue;
                    }
                    $counters['skipped']++;
                    $counters['invalid_rows']++;
                    $counters['valid_rows']--;
                    $ambiguous = $matches->count() > 1;
                    $errors[] = [
                        'import_process_id' => $import->getKey(),
                        'row_number' => $row['row'],
                        'id_ihld' => $row['id_ihld'],
                        'nama_lop' => $row['nama_lop'],
                        'error_code' => $ambiguous ? 'ihld_ambiguous' : 'ihld_category_conflict',
                        'message' => $pt3->has($key) ? 'ID IHLD sudah terdaftar pada PT3.' : ($ambiguous
                            ? 'ID IHLD ditemukan pada beberapa LOP PT2. Periksa data lama.'
                            : 'ID IHLD sudah terdaftar pada kategori PT2 lain.'),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    continue;
                }

                $projectData = $this->newPt2ProjectPayload($row, 1);
                $projectData['project_name'] = $row['project_name'] ?: $row['nama_lop'];
                $projectData['program'] = $program;
                $project = Pt2Project::create($projectData);
                $newLops[] = [
                    'pt2_project_id' => $project->getKey(),
                    'id_ihld' => $row['id_ihld'],
                    'lop_name' => $row['nama_lop'],
                    'pid_sap' => $row['pid_sap'],
                    'branch' => $row['branch'],
                    'sto' => $row['sto'],
                    'tematik' => $row['tematik'],
                    'batch' => $row['batch'],
                    'mitra_name' => $row['mitra_name'],
                    'no_sp' => $row['no_sp'],
                    'tgl_sp' => $row['tgl_sp'],
                    'tgl_toc' => $row['tgl_toc'],
                    'status_progress' => 'inisiasi',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if ($row['ihld_metadata']) {
                    $metadataByProject[$project->getKey()] = $row['ihld_metadata'];
                }
                $counters['project_created']++;
                $counters['lop_created']++;
            }

            foreach (array_chunk($newLops, 100) as $chunk) {
                Pt2Lop::insert($chunk);
            }
            if ($metadataByProject !== []) {
                $metadata = Pt2Lop::whereIn('pt2_project_id', array_keys($metadataByProject))
                    ->pluck('id_pt2_lop', 'pt2_project_id')
                    ->map(fn ($id, $project) => ['pt2_lop_id' => $id] + $metadataByProject[$project]);
                foreach ($metadata->chunk(100) as $chunk) {
                    LopIhldMetadata::insert($chunk->values()->all());
                }
            }
            foreach (array_chunk($errors, 100) as $chunk) {
                ImportProcessError::insert($chunk);
            }

            return $counters;
        }, 3);
    }

    private function lockIhldImports(): void
    {
        DB::table('customers')->where('id_customer', 1)->lockForUpdate()->firstOrFail();
    }

    private function ihldColumn(string $table): string
    {
        return app(DatabaseSchemaInspector::class)->hasColumn($table, 'normalized_ihld') ? 'normalized_ihld' : 'id_ihld';
    }

    private function persistChunk(
        array $rows,
        bool $isPt2,
        int $customerId,
        array &$counters
    ): void {
        $projectClass = $isPt2 ? Pt2Project::class : Project::class;
        $lopClass = $isPt2 ? Pt2Lop::class : Lop::class;
        $projectPk = $isPt2 ? 'id_pt2_project' : 'id_project';
        $lopProjectFk = $isPt2 ? 'pt2_project_id' : 'project_id';

        $projectGroups = [];

        foreach ($rows as $row) {
            $projectKey = $this->groupKeyForRow($row);

            if (!isset($projectGroups[$projectKey])) {
                $projectGroups[$projectKey] = $row;
                continue;
            }

            // PT2 dapat memiliki banyak LOP; ambil metadata project yang belum terisi.
            if ($isPt2) {
                foreach (['pid', 'project_name', 'program'] as $field) {
                    if (
                        empty($projectGroups[$projectKey][$field])
                        && !empty($row[$field])
                    ) {
                        $projectGroups[$projectKey][$field] = $row[$field];
                    }
                }

            }
        }

        $pidSaps = collect($projectGroups)
            ->pluck('pid_sap')
            ->filter()
            ->unique()
            ->values();

        $pids = collect($projectGroups)
            ->pluck('pid')
            ->filter()
            ->unique()
            ->values();

        $existingProjects = $projectClass::query()
            ->where('customer_id', $customerId)
            ->where(function ($query) use ($pidSaps, $pids) {
                if ($pidSaps->isNotEmpty()) {
                    $query->whereIn('pid_sap', $pidSaps);
                }

                if ($pids->isNotEmpty()) {
                    if ($pidSaps->isNotEmpty()) {
                        $query->orWhereIn('pid', $pids);
                    } else {
                        $query->whereIn('pid', $pids);
                    }
                }
            })
            ->get();

        $projectByPidSap = [];
        $projectByPid = [];

        foreach ($existingProjects as $project) {
            if (!empty($project->pid_sap)) {
                $projectByPidSap[$this->key($project->pid_sap)] = $project;
            }

            if (!empty($project->pid)) {
                $projectByPid[$this->key($project->pid)] = $project;
            }
        }

        $resolvedProjects = [];

        foreach ($projectGroups as $projectKey => $row) {
            $project = $projectByPidSap[$this->key($row['pid_sap'])] ?? null;

            if (!$project && !empty($row['pid'])) {
                $project = $projectByPid[$this->key($row['pid'])] ?? null;
            }

            if (!$project) {
                $payload = $isPt2
                    ? $this->newPt2ProjectPayload($row, $customerId)
                    : $this->newRegularProjectPayload($row, $customerId);

                $project = $projectClass::create($payload);
                $counters['project_created']++;
            } else {
                $payload = $isPt2
                    ? $this->existingPt2ProjectPayload($row)
                    : $this->existingRegularProjectPayload($row);

                $project->fill($this->nonBlankPayload($payload));

                if ($project->isDirty()) {
                    $project->save();
                    $counters['project_updated']++;
                }
            }

            $resolvedProjects[$projectKey] = $project;
        }

        $projectIds = collect($resolvedProjects)
            ->map(fn ($project) => $project->{$projectPk})
            ->filter()
            ->unique()
            ->values();

        $existingLops = $lopClass::query()
            ->whereIn($lopProjectFk, $projectIds)
            ->get();

        $regularLopByProject = [];
        $pt2LopByProjectIhld = [];

        foreach ($existingLops as $lop) {
            $projectId = $lop->{$lopProjectFk};

            if ($isPt2) {
                if (!empty($lop->id_ihld)) {
                    $pt2LopByProjectIhld[
                        $projectId . '|ihld|' . $this->key($lop->id_ihld)
                    ] = $lop;
                }
            } else {
                $regularLopByProject[$projectId] = $lop;
            }
        }

        // Resolusi package_code -> package_id (opsional, khusus LOP reguler).
        // Diambil sekaligus per chunk, bukan per-baris, biar tidak query
        // berulang -- daftar packages sendiri kecil (tabel master), jadi
        // aman diambil semua lalu dicocokkan case-insensitive di memory.
        $packageIdByCode = [];

        if (!$isPt2) {
            $hasPackageCode = collect($rows)->contains(
                fn ($row) => !empty($row['package_code'])
            );

            if ($hasPackageCode) {
                foreach (Package::query()->get(['id_package', 'package_code']) as $package) {
                    if (!empty($package->package_code)) {
                        $packageIdByCode[$this->key($package->package_code)] = $package->id_package;
                    }
                }
            }
        }

        foreach ($rows as $row) {
            $project = $resolvedProjects[$this->groupKeyForRow($row)] ?? null;

            if (!$project) {
                $counters['skipped']++;
                continue;
            }

            $projectId = $project->{$projectPk};

            if ($isPt2) {
                $lopKey = $projectId . '|ihld|' . $this->key($row['id_ihld']);
                $lop = $pt2LopByProjectIhld[$lopKey] ?? null;
            } else {
                $lop = $regularLopByProject[$projectId] ?? null;
            }

            $payload = [
                $lopProjectFk => $projectId,
                'id_ihld' => $row['id_ihld'],
                'lop_name' => $row['nama_lop'],
                'pid_sap' => $row['pid_sap'],
                'tematik' => $row['tematik'],
                'sto' => $row['sto'],
                'branch' => $row['branch'],
                'batch' => $row['batch'],
                'no_sp' => $row['no_sp'],
                'tgl_sp' => $row['tgl_sp'],
                'tgl_toc' => $row['tgl_toc'],
                'mitra_name' => $row['mitra_name'],
            ];

            if ($row['status_explicit']) {
                $payload['status_progress'] = $row['status_progress'];
            }

            if (!$isPt2) {
                $payload['program_sap'] = $row['program'];
                $payload['mapping_status'] = 'auto_matched';

                // 24 kolom lops tambahan (opsional) -- lihat ANALISA_REFACTOR_PERSIAPAN.md J.1 & K.1.
                $payload['tahun_order'] = $row['tahun_order'];
                $payload['start_tgl'] = $row['start_tgl'];
                $payload['wo_smile'] = $row['wo_smile'];
                $payload['nilai_material'] = $row['nilai_material'];
                $payload['nilai_jasa'] = $row['nilai_jasa'];
                $payload['nilai_total'] = $row['nilai_total'];
                $payload['odp_8'] = $row['odp_8'];
                $payload['odp_16'] = $row['odp_16'];
                $payload['total_port'] = $row['total_port'];
                $payload['plan_tiang'] = $row['plan_tiang'];
                $payload['realisasi_tiang'] = $row['realisasi_tiang'];
                $payload['plan_kabel'] = $row['plan_kabel'];
                $payload['realisasi_kabel'] = $row['realisasi_kabel'];
                $payload['plan_galian'] = $row['plan_galian'];
                $payload['real_galian'] = $row['real_galian'];
                $payload['nama_waspang'] = $row['nama_waspang'];
                $payload['nik_waspang'] = $row['nik_waspang'];
                $payload['nama_admin'] = $row['nama_admin'];
                $payload['nik_admin'] = $row['nik_admin'];
                $payload['est_prep'] = $row['est_prep'];
                $payload['est_izin'] = $row['est_izin'];
                $payload['est_delivery'] = $row['est_delivery'];
                $payload['est_instalasi'] = $row['est_instalasi'];
                $payload['est_golive'] = $row['est_golive'];

                if (!empty($row['package_code'])) {
                    $packageId = $packageIdByCode[$this->key($row['package_code'])] ?? null;

                    if ($packageId) {
                        $payload['package_id'] = $packageId;
                    }
                    // Kalau package_code tidak dikenali, sengaja dibiarkan
                    // kosong (bukan error) -- bisa dilengkapi lewat edit UI.
                }
            }

            $payload = $this->nonBlankPayload($payload);
            $payload[$lopProjectFk] = $projectId;

            if ($lop) {
                // BUGFIX: advanceStage() cuma ada di model Lop (reguler), TIDAK
                // ada di Pt2Lop -- sebelumnya block ini dipanggil tanpa guard
                // $isPt2 sama sekali, jadi upload PT2 yang mengubah status_progress
                // crash "Call to undefined method Pt2Lop::advanceStage()".
                // PT2 tidak punya audit trail per-stage (lop_stage_histories),
                // jadi cukup diisi langsung lewat fill()+save() seperti field lain.
                if ($isPt2) {
                    $lop->fill($payload);
                    $wasDirty = $lop->isDirty();

                    if ($wasDirty) {
                        $lop->save();
                    }

                    $counters[$wasDirty ? 'lop_updated' : 'unchanged']++;
                } else {
                    // Status progress hanya disentuh jika kolomnya dikirim eksplisit.
                    // BOQ, evidence, assignment, dan data Go-Live tetap tidak disentuh.
                    // FIX (permintaan user, log durasi per staging): status_progress
                    // di-pisah dari $payload & di-apply lewat Lop::advanceStage()
                    // (bukan ikut fill()+save() biasa) supaya perpindahan tahap
                    // dari import PID ini juga tercatat ke lop_stage_histories --
                    // lihat Lop::advanceStage() & Section BE
                    // ANALISA_REFACTOR_PERSIAPAN.md.
                    $newStageCode = $payload['status_progress'] ?? null;
                    unset($payload['status_progress']);
                    $stageWillChange = $newStageCode && $newStageCode !== $lop->status_progress;

                    $lop->fill($payload);
                    $wasDirty = $lop->isDirty();

                    if ($wasDirty) {
                        $lop->save();
                    }

                    if ($stageWillChange) {
                        $lop->advanceStage($newStageCode, auth()->id());
                    }

                    if ($wasDirty || $stageWillChange) {
                        $counters['lop_updated']++;
                    } else {
                        $counters['unchanged']++;
                    }
                }
            } else {
                // LOP baru (reguler maupun PT2) mulai dari 'inisiasi' -- PT2
                // disamakan dgn Reguler sejak penyesuaian alur PT2 baru
                // (lihat ANALISA_REFACTOR_PERSIAPAN.md Section BM).
                $payload['status_progress'] ??= 'inisiasi';
                $lop = $lopClass::create($payload);
                $counters['lop_created']++;

                if ($isPt2) {
                    $pt2LopByProjectIhld[
                        $projectId . '|ihld|' . $this->key($lop->id_ihld)
                    ] = $lop;
                } else {
                    $regularLopByProject[$projectId] = $lop;
                }
            }
        }
    }

    private function parseRow(
        array $data,
        int $rowNumber,
        bool $isPt2,
        bool $relaxedRequiredFields,
        array &$seenKeys,
        bool $byIhld = false
    ): array {
        $pid = $this->cleanValue($data['pid'] ?? null);
        $pidSap = $this->cleanValue($data['pid_sap'] ?? null);
        $idIhld = $this->cleanValue($data['id_ihld'] ?? null);
        $namaLop = $this->cleanValue($data['nama_lop'] ?? null);
        $projectName = $this->cleanValue($data['project_name'] ?? null);
        $branch = $this->cleanValue($data['branch'] ?? null);
        $sto = $this->cleanValue($data['sto'] ?? null);

        $errors = [];
        $errorCode = 'invalid_data';

        if ($byIhld) {
            $idIhld = mb_strtoupper((string) $idIhld);
            $branch = Pt3Preparation::districtKey($branch);
            if (! $isPt2) {
                $pid = $pidSap = null;
                $data['program'] = $this->normalizeProgram(mb_strtoupper($this->cleanValue($data['program'] ?? null) ?? 'OSP'), false);
                if (! in_array($data['program'], ['OSP', 'NODE B', 'HEM', 'OLO'], true)) {
                    $errors[] = 'Program harus OSP, NODE B, HEM, atau OLO.';
                    $errorCode = 'invalid_ihld_data';
                }
            }
            foreach (['ID IHLD' => [$idIhld, 100], 'Nama LOP' => [$namaLop, 255], 'Branch/District' => [$branch, 100]] as $label => [$value, $max]) {
                if ($value === null || $value === '' || mb_strlen($value) > $max) {
                    $errors[] = "{$label} wajib diisi dan maksimal {$max} karakter.";
                    $errorCode = 'invalid_ihld_data';
                }
            }
        } elseif ($isPt2) {
            if (!$pidSap) {
                $errors[] = 'PID SAP wajib diisi';
                $errorCode = 'missing_required_field';
            }

            if (!$idIhld) {
                $errors[] = 'ID IHLD wajib diisi untuk import PT2';
                $errorCode = 'missing_required_field';
            }

            if (!$namaLop) {
                $errors[] = 'Nama LOP wajib diisi';
                $errorCode = 'missing_required_field';
            }
        } elseif ($relaxedRequiredFields) {
            // PT3 (dulu "TIF / Regular"): minimal 2 dari 3 field wajib terisi --
            // PID SAP, ID IHLD, maupun Nama LOP boleh kosong asal 2 lainnya ada.
            $filledCount = (!empty($pidSap) ? 1 : 0)
                + (!empty($idIhld) ? 1 : 0)
                + (!empty($namaLop) ? 1 : 0);

            if ($filledCount < 2) {
                $errors[] = 'Minimal 2 dari 3 field (PID SAP, ID IHLD, Nama LOP) wajib diisi';
                $errorCode = 'missing_required_field';
            } elseif (!$namaLop) {
                // lop_name & project_name NOT NULL di DB -- karena minimal 2 dari 3
                // field ada dan nama_lop yang kosong, pid_sap dan/atau id_ihld pasti
                // ada, dipakai sbg placeholder nama LOP (lihat ANALISA_REFACTOR_PERSIAPAN.md Section BK).
                $namaLop = $pidSap
                    ? 'LOP ' . $pidSap . ($idIhld ? ' - IHLD ' . $idIhld : '')
                    : 'LOP IHLD ' . $idIhld;
            }
        } else {
            // Exbis (external) & lainnya: aturan lama, pid_sap & nama_lop wajib.
            if (!$pidSap) {
                $errors[] = 'PID SAP wajib diisi';
                $errorCode = 'missing_required_field';
            }

            if (!$namaLop) {
                $errors[] = 'Nama LOP wajib diisi';
                $errorCode = 'missing_required_field';
            }
        }

        if ($byIhld ? $errors === [] : (bool) $pidSap) {
            // Regular: 1 PID = 1 LOP. PT2: 1 PID boleh banyak LOP, unik per IHLD.
            $trackerKey = match (true) {
                $byIhld => $idIhld,
                $isPt2 => $this->key($pidSap) . '|ihld|' . $this->key($idIhld),
                default => $this->key($pidSap),
            };

            if (isset($seenKeys[$trackerKey])) {
                $errors[] = 'Duplikat di file pada row ' . $seenKeys[$trackerKey];
                $errorCode = $isPt2 ? 'duplicate_lop' : 'duplicate_data';
            } else {
                $seenKeys[$trackerKey] = $rowNumber;
            }
        }

        [$tglSp, $tglSpValid] = $this->cleanDate($data['tgl_sp'] ?? null);
        [$tglToc, $tglTocValid] = $this->cleanDate($data['tgl_toc'] ?? null);

        if (!$tglSpValid) {
            $errors[] = 'Tanggal SP tidak valid';
            $errorCode = 'invalid_date';
        }

        if (!$tglTocValid) {
            $errors[] = 'Tanggal TOC tidak valid';
            $errorCode = 'invalid_date';
        }

        $rawExecution = $this->cleanValue($data['execution_type'] ?? null);
        // status_project tetap dibaca sebagai alias sementara agar template lama
        // tidak langsung gagal, tetapi hasilnya selalu disimpan ke LOP.
        $rawStatus = strtolower((string) $this->cleanValue(
            $data['status_progress'] ?? $data['status_project'] ?? null
        ));

        $executionType = in_array(
            $rawExecution,
            ['kemitraan', 'swakelola', 'turnkey'],
            true
        ) ? $rawExecution : 'kemitraan';

        // PT2 disamakan istilahnya dgn flow Reguler (Section BM) -- baik alias
        // lama (init/active/close/bast) MAUPUN istilah literal lama
        // (preparation/progress/finish/redaman/dismantle/mancore/done/complete)
        // dinormalisasi ke istilah baru, supaya file import lama yang masih
        // pakai istilah lama tetap otomatis konsisten dgn data yang sudah
        // di-backfill.
        $legacyStatusMap = $isPt2
            ? [
                'init' => 'inisiasi', 'active' => 'inisiasi',
                'preparation' => 'inisiasi', 'persiapan' => 'inisiasi',
                'progress' => 'instalasi',
                'finish' => 'finishing', 'redaman' => 'finishing', 'dismantle' => 'finishing',
                'mancore' => 'fi_ogp_golive', 'done' => 'fi_ogp_golive', 'complete' => 'fi_ogp_golive',
                'close' => 'fi_ogp_golive', 'bast' => 'fi_ogp_golive',
            ]
            : [
                'init' => 'inisiasi',
                'active' => 'inisiasi',
                'close' => 'finishing',
                'bast' => 'fi_ogp_golive',
            ];

        $statusProgress = $legacyStatusMap[$rawStatus] ?? $rawStatus;
        $allowedStatuses = $isPt2
            ? ['inisiasi', 'survey', 'instalasi', 'finishing', 'fi_ogp_golive', 'golive', 'drop']
            : ['inisiasi', 'survey', 'perizinan', 'material_delivery', 'persiapan_instalasi', 'instalasi', 'pengukuran', 'finishing', 'fi_ogp_golive', 'golive', 'hold', 'drop'];

        if (!in_array($statusProgress, $allowedStatuses, true)) {
            $statusProgress = 'inisiasi';
        }

        return [
            'row' => [
                'row' => $rowNumber,
                'pid' => $pid,
                'pid_sap' => $pidSap,
                'pid_for_project' => $pid ?: $pidSap,
                'project_name' => $projectName,
                'nama_lop' => $namaLop,
                'id_ihld' => $idIhld,
                'program' => $this->normalizeProgram(
                    $this->cleanValue($data['program'] ?? null) ?? ($byIhld ? 'OSP' : null),
                    $isPt2
                ),
                'branch' => $branch,
                'sto' => $sto,
                'mitra_name' => $this->cleanValue($data['mitra_name'] ?? null),
                'tematik' => $this->cleanValue($data['tematik'] ?? null),
                'batch' => $this->cleanValue($data['batch'] ?? null),
                'no_sp' => $this->cleanValue($data['no_sp'] ?? null),
                'tgl_sp' => $tglSp,
                'tgl_toc' => $tglToc,
                'execution_type' => $executionType,
                'status_progress' => $statusProgress,
                'execution_explicit' => !empty($rawExecution),
                'status_explicit' => !empty($rawStatus),

                // 24 kolom lops tambahan (opsional, khusus LOP reguler --
                // lihat ANALISA_REFACTOR_PERSIAPAN.md bagian J.1 & K.1).
                // Tanggal yang tidak valid/tidak diisi cukup jadi null, tidak
                // memblokir baris (beda dengan tgl_sp/tgl_toc yang wajib).
                'tahun_order' => $this->cleanInt($data['tahun_order'] ?? null),
                'start_tgl' => $this->cleanDate($data['start_tgl'] ?? null)[0],
                'wo_smile' => $this->cleanValue($data['wo_smile'] ?? null),
                'nilai_material' => $this->cleanValue($data['nilai_material'] ?? null),
                'nilai_jasa' => $this->cleanValue($data['nilai_jasa'] ?? null),
                'nilai_total' => $this->cleanValue($data['nilai_total'] ?? null),
                'odp_8' => $this->cleanInt($data['odp_8'] ?? null),
                'odp_16' => $this->cleanInt($data['odp_16'] ?? null),
                'total_port' => $this->cleanInt($data['total_port'] ?? null),
                'plan_tiang' => $this->cleanValue($data['plan_tiang'] ?? null),
                'realisasi_tiang' => $this->cleanValue($data['realisasi_tiang'] ?? null),
                'plan_kabel' => $this->cleanValue($data['plan_kabel'] ?? null),
                'realisasi_kabel' => $this->cleanValue($data['realisasi_kabel'] ?? null),
                'plan_galian' => $this->cleanValue($data['plan_galian'] ?? null),
                'real_galian' => $this->cleanValue($data['real_galian'] ?? null),
                'nama_waspang' => $this->cleanValue($data['nama_waspang'] ?? null),
                'nik_waspang' => $this->cleanValue($data['nik_waspang'] ?? null),
                'nama_admin' => $this->cleanValue($data['nama_admin'] ?? null),
                'nik_admin' => $this->cleanValue($data['nik_admin'] ?? null),
                'est_prep' => $this->cleanDate($data['est_prep'] ?? null)[0],
                'est_izin' => $this->cleanDate($data['est_izin'] ?? null)[0],
                'est_delivery' => $this->cleanDate($data['est_delivery'] ?? null)[0],
                'est_instalasi' => $this->cleanDate($data['est_instalasi'] ?? null)[0],
                'est_golive' => $this->cleanDate($data['est_golive'] ?? null)[0],
                'package_code' => $this->cleanValue($data['package_code'] ?? null),
            ],
            'errors' => $errors,
            'error_code' => $errorCode,
        ];
    }

    private function readHeaders(
        $reader,
        string $filePath,
        string $highestColumn
    ): array {
        $filter = new PidChunkReadFilter();
        $filter->setRows(2, 1);

        $reader->setReadFilter($filter);

        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getActiveSheet();

        $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);
        $headers = [];

        for ($columnIndex = 1; $columnIndex <= $highestColumnIndex; $columnIndex++) {
            $columnLetter = Coordinate::stringFromColumnIndex($columnIndex);
            $value = (string) $sheet->getCell($columnLetter . '1')->getValue();
            if (str_starts_with($value, "\xEF\xBB\xBF")) {
                $value = substr($value, 3);
            }
            $header = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));

            if ($header !== '') {
                $headers[$columnLetter] = $header;
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet, $sheet);

        return $headers;
    }

    private function updateImportProgress(
        ImportProcess $import,
        array $counters,
        int $processedRows,
        int $progress,
        string $stage,
        bool $byIhld,
    ): void {
        $import->update([
            'current_stage' => $stage,
            'progress' => $progress,
            'processed_rows' => $processedRows,
            'valid_rows' => $counters['valid_rows'],
            'invalid_rows' => $counters['invalid_rows'],
            'created_count' => $counters['lop_created'] + ($byIhld ? 0 : $counters['project_created']),
            'updated_count' => $counters['lop_updated'] + ($byIhld ? 0 : $counters['project_updated']),
            'unchanged_count' => $counters['unchanged'],
            'skipped_count' => $counters['skipped'],
            'summary' => array_filter([
                'options' => data_get($import->summary, 'options'),
                'project_created' => $counters['project_created'],
                'project_updated' => $counters['project_updated'],
                'lop_created' => $counters['lop_created'],
                'lop_updated' => $counters['lop_updated'],
                'unchanged' => $counters['unchanged'],
                'skipped' => $counters['skipped'],
            ], static fn ($value) => $value !== null),
        ]);
    }

    private function failValidation(
        ImportProcess $import,
        string $message
    ): array {
        $import->update([
            'status' => ImportProcess::STATUS_FAILED,
            'current_stage' => 'Validasi import gagal',
            'error_message' => $message,
            'finished_at' => now(),
        ]);

        return [
            'success' => false,
            'status' => 'failed',
            'message' => $message,
        ];
    }

    private function newPt2ProjectPayload(array $row, int $customerId): array
    {
        return $this->nonBlankPayload([
            'customer_id' => $customerId,
            'pid' => $row['pid_for_project'],
            'pid_sap' => $row['pid_sap'],
            'project_name' => $row['project_name'] ?: 'PT 2 - ' . $row['pid_sap'],
            'program' => 'PT 2',
            // Legacy metadata saja; filter PT2 tetap harus membaca pt2_lops.branch/sto.
            'branch' => $row['branch'],
            'sto' => $row['sto'],
            'mitra_name' => $row['mitra_name'],
        ]);
    }

    private function existingPt2ProjectPayload(array $row): array
    {
        $payload = [
            'pid' => $row['pid_for_project'],
            'pid_sap' => $row['pid_sap'],
            'program' => 'PT 2',
        ];

        // project_name hanya berubah jika memang dikirim eksplisit di file.
        if (!empty($row['project_name'])) {
            $payload['project_name'] = $row['project_name'];
        }

        return $payload;
    }

    private function newRegularProjectPayload(array $row, int $customerId): array
    {
        return $this->nonBlankPayload([
            'customer_id' => $customerId,
            'pid' => $row['pid_for_project'],
            'pid_sap' => $row['pid_sap'],
            'project_name' => $row['project_name'] ?: $row['nama_lop'],
            'program' => $row['program'],
            'branch' => $row['branch'],
            'sto' => $row['sto'],
            'mitra_name' => $row['mitra_name'],
            'execution_type' => $row['execution_type'],
        ]);
    }

    private function existingRegularProjectPayload(array $row): array
    {
        $payload = [
            'pid' => $row['pid_for_project'],
            'pid_sap' => $row['pid_sap'],
            'project_name' => $row['project_name'] ?: $row['nama_lop'],
            'program' => $row['program'],
            'branch' => $row['branch'],
            'sto' => $row['sto'],
            'mitra_name' => $row['mitra_name'],
        ];

        if ($row['execution_explicit']) {
            $payload['execution_type'] = $row['execution_type'];
        }

        return $payload;
    }

    private function normalizeProgram(?string $program, bool $isPt2): ?string
    {
        if ($isPt2) {
            return 'PT 2';
        }

        if (!$program) {
            return null;
        }

        $normalized = strtoupper(
            preg_replace('/[^a-zA-Z0-9]/', '', $program)
        );

        return match ($normalized) {
            'PT2', 'PT02' => 'PT 2',
            'NODEB', 'NODE0B' => 'NODE B',
            default => trim($program),
        };
    }

    private function nonBlankPayload(array $payload): array
    {
        return array_filter(
            $payload,
            static fn ($value) => $value !== null && $value !== ''
        );
    }

    private function cleanValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_float($value) && floor($value) === $value) {
            $value = (string) (int) $value;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Bersihkan angka dari format umum spreadsheet ("1.000", "1,000", " 24 ")
     * jadi integer bersih. Return null kalau kosong/tidak bisa dibaca sebagai
     * angka -- dibiarkan null (bukan error) karena kolom-kolom yang memakai
     * ini semuanya opsional.
     */
    private function cleanInt(mixed $value): ?int
    {
        $cleaned = $this->cleanValue($value);

        if ($cleaned === null) {
            return null;
        }

        $numeric = preg_replace('/[^\d\-]/', '', $cleaned);

        return ($numeric === '' || $numeric === '-') ? null : (int) $numeric;
    }

    /**
     * Return: [tanggal Y-m-d|null, valid bool]
     */
    private function cleanDate(mixed $value): array
    {
        if ($value === null || trim((string) $value) === '') {
            return [null, true];
        }

        try {
            if (is_numeric($value)) {
                return [
                    ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d'),
                    true,
                ];
            }
        } catch (Throwable) {
            return [null, false];
        }

        $value = trim((string) $value);

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = DateTimeImmutable::getLastErrors();

            if (
                $date !== false
                && ($errors === false
                    || (($errors['warning_count'] ?? 0) === 0
                        && ($errors['error_count'] ?? 0) === 0))
            ) {
                return [$date->format('Y-m-d'), true];
            }
        }

        return [null, false];
    }

    private function key(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /**
     * Kunci grouping/resolusi project per row. Untuk row PT3 (internal) yang
     * PID SAP-nya kosong (diizinkan sejak aturan "minimal 2 dari 3 field"),
     * TIDAK boleh dikunci pakai key(pid_sap) kosong -- itu bikin semua row
     * tanpa PID SAP saling tertimpa/tergabung jadi satu project/LOP yang sama.
     * Row seperti ini diberi kunci unik per nomor baris supaya masing-masing
     * SELALU jadi project & LOP baru sendiri (lihat ANALISA_REFACTOR_PERSIAPAN.md
     * Section BK).
     */
    private function groupKeyForRow(array $row): string
    {
        if (!empty($row['pid_sap'])) {
            return $this->key($row['pid_sap']);
        }

        return '__no_pid_sap__row_' . $row['row'];
    }

    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($this->cleanValue($value) !== null) {
                return false;
            }
        }

        return true;
    }

    private function jsonSafeRow(array $row): array
    {
        $safe = [];

        foreach ($row as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $safe[$key] = $value->format(DATE_ATOM);
            } elseif (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            } else {
                $safe[$key] = (string) $value;
            }
        }

        return $safe;
    }
}
