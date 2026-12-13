<?php

namespace Tests\Feature;

use App\Models\ImportProcess;
use App\Services\BoqWorkbookExport;
use App\Services\Imports\BoqImportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BoqImportPerformanceTest extends TestCase
{
    public function test_streamed_boq_export_can_be_opened_and_keeps_numeric_amounts(): void
    {
        $headers = array_fill(0, 18, 'Data');
        $headers[0] = 'PID';
        $row = array_fill(0, 18, '-');
        $row[0] = '00015';
        $row[2] = 'Pekerjaan A & B <9';
        $row[16] = 1250.5;
        $row[17] = 2501;
        $path = app(BoqWorkbookExport::class)->write($headers, (function () use ($row) {
            yield $row;
        })());

        try {
            $workbook = (new XlsxReader)->load($path);
            $sheet = $workbook->getActiveSheet();

            $this->assertSame('Data BOQ', $sheet->getTitle());
            $this->assertSame('00015', (string) $sheet->getCell('A2')->getValue());
            $this->assertSame('Pekerjaan A & B <9', (string) $sheet->getCell('C2')->getValue());
            $this->assertSame(1250.5, $sheet->getCell('Q2')->getValue());
            $this->assertSame('#,##0', $sheet->getStyle('Q2')->getNumberFormat()->getFormatCode());
            $this->assertSame('A1:R2', $sheet->getAutoFilter()->getRange());
            $this->assertSame('A2', $sheet->getFreezePane());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_regular_import_resolves_customer_once_and_keeps_existing_boq(): void
    {
        $this->createSchema();
        Storage::fake('local');

        DB::table('packages')->insert(['id_package' => 5, 'customer_id' => 2]);
        DB::table('projects')->insert(['id_project' => 11, 'customer_id' => 2]);
        DB::table('lops')->insert(['id_lop' => 21, 'project_id' => 11, 'id_ihld' => 'LOP-A', 'package_id' => 5]);
        DB::table('designators')->insert([
            ['id_designator' => 31, 'customer_id' => 2, 'designator' => 'M-CABLE'],
            ['id_designator' => 32, 'customer_id' => 1, 'designator' => 'M-CABLE'],
        ]);
        DB::table('designator_package_prices')->insert(['designator_id' => 31, 'package_id' => 5, 'price' => 100]);

        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray(array_merge([
            ['DESIGNATOR', 'LOP-A', null, 'LOP-A'],
            ['M-CABLE', 10, 500, 99],
        ], array_fill(0, 149, ['M-CABLE', 80, 600, 100])));
        (new Xlsx($sheet))->save(Storage::disk('local')->path('boq.xlsx'));
        $sheet->disconnectWorksheets();

        $import = ImportProcess::create([
            'import_type' => ImportProcess::TYPE_BOQ,
            'project_type' => 'regular',
            'customer_id' => 2,
            'stored_file_path' => 'boq.xlsx',
            'disk' => 'local',
            'summary' => ['options' => ['package_id' => 5, 'mapping_by' => 'id_ihld']],
        ]);

        DB::enableQueryLog();
        try {
            app(BoqImportService::class)->process($import);
            $queryLog = array_column(DB::getQueryLog(), 'query');
            $queries = implode("\n", $queryLog);
        } finally {
            DB::disableQueryLog();
        }

        $this->assertStringNotContainsString('select "customer_id" from "projects"', $queries);
        $boqReads = array_filter($queryLog, fn (string $query) => str_contains($query, 'from "boq_items"'));
        $this->assertLessThanOrEqual(4, count($boqReads), 'Pemeriksaan BOQ mengikuti jumlah batch.');
        $this->assertSame(ImportProcess::STATUS_COMPLETED, $import->status);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(299, $import->unchanged_count);
        $this->assertSame(300, $import->summary['volume_items']);
        $this->assertSame(0, $import->summary['price_missing']);
        $this->assertDatabaseCount('boq_items', 1);
        $this->assertDatabaseHas('boq_items', ['lop_id' => 21, 'designator_id' => 31, 'quantity_plan' => 10]);
    }

    private function createSchema(): void
    {
        Schema::create('packages', function (Blueprint $table): void {
            $table->id('id_package');
            $table->unsignedBigInteger('customer_id');
            $table->string('package_code')->nullable();
            $table->string('package_name')->nullable();
        });
        Schema::create('projects', function (Blueprint $table): void {
            $table->id('id_project');
            $table->unsignedBigInteger('customer_id');
        });
        Schema::create('lops', function (Blueprint $table): void {
            $table->id('id_lop');
            $table->unsignedBigInteger('project_id');
            $table->string('id_ihld');
            $table->unsignedBigInteger('package_id');
            $table->timestamps();
        });
        Schema::create('designators', function (Blueprint $table): void {
            $table->id('id_designator');
            $table->unsignedBigInteger('customer_id');
            $table->string('designator');
            $table->string('pair_code')->nullable();
            $table->string('item_name')->nullable();
            $table->string('unit')->nullable();
        });
        Schema::create('designator_package_prices', function (Blueprint $table): void {
            $table->id('id_price');
            $table->unsignedBigInteger('designator_id');
            $table->unsignedBigInteger('package_id');
            $table->decimal('price', 18, 2);
        });
        Schema::create('boq_items', function (Blueprint $table): void {
            $table->id('id_boq');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('lop_id');
            $table->unsignedBigInteger('designator_id');
            $table->string('designator');
            $table->string('item_name')->nullable();
            $table->string('unit')->nullable();
            $table->integer('quantity_plan');
            $table->integer('quantity_actual');
        });
        Schema::create('import_processes', function (Blueprint $table): void {
            $table->id('id_import');
            foreach (['import_type', 'project_type', 'stored_file_path', 'disk', 'status', 'current_stage', 'error_message'] as $field) {
                $table->string($field)->nullable();
            }
            foreach (['customer_id', 'progress', 'total_rows', 'processed_rows', 'valid_rows', 'invalid_rows', 'created_count', 'updated_count', 'unchanged_count', 'skipped_count'] as $field) {
                $table->integer($field)->nullable();
            }
            $table->json('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }
}
