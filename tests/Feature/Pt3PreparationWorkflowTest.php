<?php

namespace Tests\Feature;

use App\Models\ImportProcess;
use App\Models\Lop;
use App\Models\Pt2Lop;
use App\Models\Pt3ClosingDocument;
use App\Models\Pt3Preparation;
use App\Models\User;
use App\Services\Imports\PidImportService;
use App\Services\Imports\IhldWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class Pt3PreparationWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::unprepared(<<<'SQL'
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, name TEXT, username TEXT, nik TEXT,
                role TEXT, role_id INTEGER, status TEXT, last_activity_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE roles (id_roles INTEGER PRIMARY KEY, code TEXT UNIQUE, name TEXT,
                description TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE customers (id_customer INTEGER PRIMARY KEY, customer_code TEXT, customer_name TEXT, is_active BOOL DEFAULT 1);
            CREATE TABLE projects (id_project INTEGER PRIMARY KEY, customer_id INTEGER, project_name TEXT,
                pid TEXT, pid_sap TEXT, program TEXT, branch TEXT, sto TEXT, mitra_name TEXT, execution_type TEXT,
                kml_file TEXT, kml_lat REAL, kml_lng REAL, created_at TEXT, updated_at TEXT);
            CREATE TABLE lops (id_lop INTEGER PRIMARY KEY, project_id INTEGER, id_ihld TEXT COLLATE NOCASE, lop_name TEXT,
                program_sap TEXT, branch TEXT, sto TEXT, batch TEXT, package_id INTEGER, start_tgl TEXT, mapping_status TEXT,
                status_progress TEXT, sdi_approval_status TEXT, is_golive BOOL DEFAULT 0, golive_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_projects (id_pt2_project INTEGER PRIMARY KEY, customer_id INTEGER, project_name TEXT,
                pid TEXT, pid_sap TEXT, program TEXT, branch TEXT, sto TEXT, mitra_name TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_lops (id_pt2_lop INTEGER PRIMARY KEY, pt2_project_id INTEGER,
                id_ihld TEXT COLLATE NOCASE, lop_name TEXT, pid_sap TEXT, branch TEXT, sto TEXT, tematik TEXT,
                batch TEXT, mitra_name TEXT, no_sp TEXT, tgl_sp TEXT, tgl_toc TEXT, status_progress TEXT,
                package_id INTEGER, sdi_approval_status TEXT, is_golive BOOL DEFAULT 0, golive_at TEXT,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE boq_items (id_boq INTEGER PRIMARY KEY, lop_id INTEGER, project_id INTEGER,
                designator TEXT, item_name TEXT, unit TEXT, quantity_plan INTEGER, designator_id INTEGER, quantity_actual REAL);
            CREATE TABLE designators (id_designator INTEGER PRIMARY KEY, customer_id INTEGER, designator TEXT, pair_code TEXT, item_name TEXT, unit TEXT, type TEXT);
            CREATE TABLE designator_package_prices (id_price INTEGER PRIMARY KEY, designator_id INTEGER, package_id INTEGER, price TEXT);
            CREATE TABLE pt2_assignments (id_pt2_assignment INTEGER PRIMARY KEY, pt2_lop_id INTEGER,
                pt2_project_id INTEGER, teknisi_id INTEGER, assigned_by INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_boq_items (id_pt2_boq INTEGER PRIMARY KEY, pt2_project_id INTEGER, pt2_lop_id INTEGER,
                designator_id INTEGER, designator TEXT, item_name TEXT, unit TEXT, quantity_plan REAL, quantity_actual REAL,
                unit_price REAL, total_price REAL, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_evidences (id_pt2_evidence INTEGER PRIMARY KEY, pt2_lop_id INTEGER, pt2_project_id INTEGER,
                stage TEXT, evidence_type TEXT, file_path TEXT, status TEXT, uploaded_by INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE surveys_pt2 (pt2_lop_id INTEGER);
            CREATE TABLE mancores_pt2 (pt2_lop_id INTEGER);
            CREATE TABLE dismantles_pt2 (pt2_lop_id INTEGER);
            CREATE TABLE packages (id_package INTEGER PRIMARY KEY, package_name TEXT, package_code TEXT, customer_id INTEGER);
            CREATE TABLE evidences (id_evidence INTEGER PRIMARY KEY, project_id INTEGER, status TEXT,
                uploaded_by INTEGER, stage TEXT, evidence_type TEXT, file_path TEXT, latitude REAL, longitude REAL, description TEXT,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE pro_assign (id_proassign INTEGER PRIMARY KEY, project_id INTEGER, waspang_id INTEGER, teknisi_id INTEGER, assigned_by INTEGER,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE notifications (id_notification INTEGER PRIMARY KEY, user_id INTEGER, project_id INTEGER,
                type TEXT, title TEXT, message TEXT, redirect_url TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE telegram_webhook_events (id_tele_webhook INTEGER PRIMARY KEY, event_type TEXT, recipient_type TEXT,
                recipient_user_id INTEGER, recipient_role TEXT, project_id INTEGER, lop_id INTEGER, title TEXT, message TEXT,
                payload TEXT, status TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE project_stages (id INTEGER PRIMARY KEY, code TEXT UNIQUE, label TEXT, phase_group TEXT,
                sequence INTEGER, color TEXT, is_active BOOL, description TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE lop_stage_histories (id INTEGER PRIMARY KEY, lop_id INTEGER, stage_code TEXT,
                entered_at TEXT, completed_at TEXT, completed_by INTEGER, note TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE project_activity_logs (id_project_activity INTEGER PRIMARY KEY, project_id INTEGER, lop_id INTEGER,
                user_id INTEGER, target_user_id INTEGER, evidence_id INTEGER, activity_type TEXT, title TEXT, description TEXT,
                stage TEXT, status_before TEXT, status_after TEXT, meta TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE import_processes (id_import INTEGER PRIMARY KEY, uuid TEXT, import_type TEXT, project_type TEXT,
                customer_id INTEGER, original_file_name TEXT, stored_file_path TEXT, disk TEXT, status TEXT, current_stage TEXT,
                progress INTEGER, total_rows INTEGER, processed_rows INTEGER, valid_rows INTEGER, invalid_rows INTEGER,
                created_count INTEGER, updated_count INTEGER, unchanged_count INTEGER, skipped_count INTEGER,
                summary TEXT, error_message TEXT, uploaded_by INTEGER, started_at TEXT, finished_at TEXT,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE import_processes_errors (id_error INTEGER PRIMARY KEY, import_process_id INTEGER, row_number INTEGER,
                customer_id INTEGER, pid_sap TEXT, id_ihld TEXT, nama_lop TEXT, error_code TEXT, message TEXT, row_data TEXT,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE import_logs (id INTEGER PRIMARY KEY, type TEXT, file_name TEXT, uploaded_by INTEGER, total_rows INTEGER,
                imported INTEGER, updated INTEGER, skipped INTEGER, status TEXT, created_at TEXT, updated_at TEXT);
        SQL);

        (require database_path('migrations/2026_12_10_100000_create_pt3_preparation_workflow.php'))->up();
        (require database_path('migrations/2026_12_10_110000_index_pt2_lops_for_ihld_import.php'))->up();
        (require database_path('migrations/2026_12_10_120000_create_project_ihld_import_metadata.php'))->up();
        (require database_path('migrations/2026_12_10_130000_add_go_deploy_project_stage.php'))->up();
        (require database_path('migrations/2026_12_11_110000_add_mitra_name_to_users.php'))->up();
        (require database_path('migrations/2026_12_12_110000_add_labeling_item_ids_to_pt3_preparations.php'))->up();
        (require database_path('migrations/2026_12_13_120000_add_go_deploy_started_at_to_pt3_preparations.php'))->up();
        DB::table('roles')->insert([
            ['code' => 'waspang', 'name' => 'Mitra'],
            ['code' => 'superadmin', 'name' => 'Superadmin'],
        ]);
        DB::table('customers')->insert(['id_customer' => 1, 'customer_code' => 'TIF']);
        DB::table('packages')->insert(['id_package' => 1, 'package_name' => 'Package PT3', 'package_code' => 'PKG-1', 'customer_id' => 1]);
        DB::table('designators')->insert(['id_designator' => 1, 'customer_id' => 1, 'designator' => 'M-CABLE']);
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
        $this->withoutVite();
    }

    public function test_pt3_closing_routes_through_the_area_admin_and_branch_supervisor_in_order(): void
    {
        (require database_path('migrations/2026_12_13_110000_create_lop_closings_table.php'))->up();
        (require database_path('migrations/2026_12_13_121000_add_baut_reconciliation_to_lop_closings.php'))->up();
        (require database_path('migrations/2026_12_13_122000_create_pt3_closing_documents_table.php'))->up();
        (require database_path('migrations/2026_12_13_123000_record_baut_attachments_for_lact.php'))->up();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(8, 0));
        DB::statement('ALTER TABLE evidences ADD COLUMN boq_item_id INTEGER');
        $admin = $this->account('admin_tif');
        $otherArea = $this->account('admin_tif');
        $otherArea->update(['area_id' => 4]);
        $mitra = $this->account('waspang');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $reviewer->update(['area_id' => 3, 'region' => 'BALNUS']);
        $outside = $this->account('waspang_tif', 'MATARAM');
        $outside->update(['area_id' => 3, 'region' => 'BALNUS']);
        $lop = $this->importIhld($admin, "CLOSING-PT3,LOP Closing Kupang,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->actingAs($reviewer)->post(route('pt3.preparation.assign', $lop), ['mitra_id' => $mitra->getKey()])
            ->assertSessionHasNoErrors();
        $args = ['pt3', $lop->getKey()];
        $detail = route('closing.show', $args);
        $submit = route('closing.mitra.submit', $args);
        $approve = route('closing.admin.approve', $args);

        $this->actingAs($mitra)->post($submit)->assertNotFound();
        $lop->update(['status_progress' => 'golive', 'is_golive' => true, 'golive_at' => '2026-12-01 14:00:00']);
        $this->actingAs($this->account('waspang'))->post($submit)->assertNotFound();
        $this->actingAs($mitra)->get($detail)->assertOk()->assertSee('Opsional')->assertSee('Upload NDE Permintaan Uji Terima')
            ->assertSee('SLA Closing · 7 hari')->assertSee('08 Dec 2026')->assertSee('Sisa 6 hari');
        $this->post($submit)->assertSessionHasNoErrors();
        $this->post($submit)->assertSessionHasErrors('closing');
        $this->assertDatabaseHas('lop_closings', ['lop_id' => $lop->getKey(), 'request_path' => null, 'request_by' => $mitra->getKey()]);

        $this->actingAs($reviewer)->get($detail)->assertNotFound();
        $this->actingAs($otherArea)->get($detail)->assertNotFound();
        $this->get(route('closing.admin.index'))->assertOk()->assertDontSee('LOP Closing Kupang');
        $this->actingAs($admin)->get(route('closing.admin.index'))->assertOk()->assertSee('LOP Closing Kupang')
            ->assertSee('aria-haspopup="dialog"', false)->assertSee('Proses Permintaan Uji Terima')
            ->assertSee('id="closing-approval-document"', false)->assertSee('NDE Penunjukan Tim');
        $this->get($detail)->assertOk()->assertSee('Upload NDE Penunjukan Tim');
        $this->post($approve)->assertSessionHasErrors('document');
        $this->postJson($approve)->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson($approve, ['document' => UploadedFile::fake()->create('penunjukan.pdf', 20, 'application/pdf')])
            ->assertOk()->assertJsonPath('message', 'Permintaan disetujui dan diteruskan ke Waspang TIF.')
            ->assertSessionHas('success');
        $this->get(route('closing.admin.index', ['tab' => 'history']))->assertOk()
            ->assertSee('Lihat Detail')->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('Detail Persetujuan Uji Terima')->assertSee('Disetujui oleh')->assertSee('NDE Penunjukan Tim')
            ->assertDontSee('Setujui & Kirim ke Waspang TIF')->assertDontSee('fileRequired\\u0022', false);
        $this->get(route('closing.download', [...$args, 'appointment']))->assertDownload('NDE Penunjukan Tim.pdf');

        $this->actingAs($outside)->get($detail)->assertNotFound();
        $this->get(route('closing.waspang.index'))->assertOk()->assertDontSee('LOP Closing Kupang');
        $this->actingAs($reviewer)->get(route('closing.waspang.index'))->assertOk()->assertSee('LOP Closing Kupang')
            ->assertSee('Menunggu CT')->assertSee('Proses CT')->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('NDE Penunjukan Tim')->assertSee('Saya memverifikasi bahwa LOP ini lolos Commissioning Test.');
        $this->get($detail)->assertOk()->assertSee('Verifikasi Lolos CT');
        $rekon = route('closing.waspang.verify', [...$args, 'rekon']);
        $this->post($rekon, ['confirmed' => 1])->assertSessionHasErrors('closing');
        $this->post(route('closing.waspang.verify', [...$args, 'ut']), ['confirmed' => 1])->assertSessionHasErrors('closing');
        $this->post(route('closing.waspang.verify', [...$args, 'ct']))->assertSessionHasErrors('confirmed');
        $this->postJson(route('closing.waspang.verify', [...$args, 'ct']))
            ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson(route('closing.waspang.verify', [...$args, 'ct']), ['confirmed' => 1])
            ->assertOk()->assertJsonPath('message', 'Commissioning Test (CT) berhasil disimpan.')->assertSessionHas('success');
        $this->get(route('closing.waspang.index'))->assertOk()->assertSee('Proses UT');
        $this->post(route('closing.waspang.verify', [...$args, 'ut']), [
            'confirmed' => 1,
            'document' => UploadedFile::fake()->create('bukti-ut.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->get(route('closing.waspang.index'))->assertOk()->assertSee('Proses LACT');

        $this->post(route('closing.waspang.verify', [...$args, 'lact']), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->postJson($rekon, ['confirmed' => 1])->assertUnprocessable()->assertJsonValidationErrors('closing');
        $this->get($detail)->assertOk()->assertSee('Generate BAUT dan LACT final untuk LOP ini');
        foreach (['baut', 'lact'] as $kind) {
            Storage::disk('local')->put("test/{$kind}.docx", 'Word fixture');
            Pt3ClosingDocument::create([
                'lop_id' => $lop->getKey(), 'kind' => $kind, 'field_values' => [], 'photos' => [],
                'generated_path' => "test/{$kind}.docx", 'generated_at' => now(),
                'baut_source_path' => $kind === 'lact' ? 'test/baut.docx' : null,
            ]);
        }
        $this->get(route('closing.waspang.index'))->assertOk()->assertSee('LOP Closing Kupang')->assertSee('Proses Rekon BAUT');
        $this->get(route('closing.waspang.index', ['tab' => 'history']))->assertOk()->assertDontSee('LOP Closing Kupang');

        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(23, 0));
        $this->get($detail)->assertOk()->assertSee('Tenggat hari ini');
        $this->travelTo(now()->addDay());
        $this->postJson($rekon)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($rekon, [
            'confirmed' => 1,
            'document' => UploadedFile::fake()->create('baut-rekon.pdf', 20, 'application/pdf'),
        ])->assertOk()->assertJsonPath('message', 'Rekon BAUT berhasil disimpan.');
        $this->travel(10)->days();
        $this->get(route('closing.waspang.index'))->assertOk()->assertDontSee('LOP Closing Kupang');
        $this->get(route('closing.waspang.index', ['tab' => 'history']))->assertOk()->assertSee('Closing Selesai')
            ->assertSee('Lihat Detail')->assertSee('Detail Closing')->assertSee('Bukti Uji Terima')->assertSee('Terlambat 1 hari');
        $this->get(route('closing.download', [...$args, 'ut']))->assertDownload('Bukti Uji Terima.pdf');
        $this->get(route('closing.download', [...$args, 'rekon']))->assertDownload('Dokumen BAUT Hasil Rekon.pdf');
        $this->get(route('admin.evidences.review.project', $lop->project_id))->assertOk()->assertSee('Tahapan Closing')->assertSee('Buka Closing');
        $this->assertDatabaseHas('lops', ['id_lop' => $lop->getKey(), 'status_progress' => 'golive', 'is_golive' => 1]);
        $this->assertDatabaseHas('project_activity_logs', ['lop_id' => $lop->getKey(), 'activity_type' => 'closing_rekon']);
    }

    public function test_pt2_untsel_mitra_can_submit_closing_with_an_optional_nde(): void
    {
        (require database_path('migrations/2026_08_22_000000_create_baut_generates_table.php'))->up();
        (require database_path('migrations/2026_08_24_000000_create_lact_generates_table.php'))->up();
        (require database_path('migrations/2026_12_13_110000_create_lop_closings_table.php'))->up();
        (require database_path('migrations/2026_12_13_121000_add_baut_reconciliation_to_lop_closings.php'))->up();
        (require database_path('migrations/2026_12_13_122000_create_pt3_closing_documents_table.php'))->up();
        (require database_path('migrations/2026_12_13_123000_record_baut_attachments_for_lact.php'))->up();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(8, 0));
        $admin = $this->account('admin_tif');
        $mitra = $this->account('waspang');
        $project = DB::table('pt2_projects')->insertGetId(['program' => 'PT 2 UNTSEL', 'project_name' => 'Closing UNTSEL']);
        $lop = DB::table('pt2_lops')->insertGetId([
            'pt2_project_id' => $project, 'id_ihld' => 'CLOSING-UNTSEL', 'lop_name' => 'LOP Closing UNTSEL',
            'branch' => 'KUPANG', 'status_progress' => 'fi_ogp_golive', 'sdi_approval_status' => 'approved',
            'golive_at' => '2026-12-01 14:00:00',
        ]);
        DB::table('pt2_assignments')->insert(['pt2_project_id' => $project, 'pt2_lop_id' => $lop, 'teknisi_id' => $mitra->getKey()]);
        DB::table('lop_ihld_metadata')->insert([
            'pt2_lop_id' => $lop, 'ihld_location_id' => DB::table('ihld_locations')->where('branch', 'KUPANG')->value('id'),
        ]);
        $args = ['pt2', $lop];
        $this->actingAs($mitra)->get(route('closing.show', $args))->assertOk()->assertSee('PT 2 UNTSEL')
            ->assertSee('Sisa 6 hari');
        $this->post(route('closing.mitra.submit', $args), ['document' => UploadedFile::fake()->create('permintaan.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $this->get(route('closing.download', [...$args, 'request']))->assertDownload('NDE Permintaan Uji Terima.pdf');
        $this->actingAs($admin)->get(route('closing.admin.index', ['category' => 'pt2']))->assertOk()->assertDontSee('LOP Closing UNTSEL');
        $this->get(route('closing.admin.index', ['category' => 'pt2_untsel']))->assertOk()->assertSee('LOP Closing UNTSEL');
        $this->assertDatabaseHas('project_activity_logs', ['lop_id' => $lop, 'activity_type' => 'closing_request_pt2']);

        $this->post(route('closing.admin.approve', $args), [
            'document' => UploadedFile::fake()->create('penunjukan.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $reviewer->update(['area_id' => 3, 'region' => 'BALNUS']);
        $this->actingAs($reviewer)->get(route('admin.pt2.baut.editor', $lop))->assertNotFound();
        foreach (['ct', 'ut', 'lact'] as $step) {
            $this->post(route('closing.waspang.verify', [...$args, $step]), ['confirmed' => 1])->assertSessionHasNoErrors();
        }
        $rekon = route('closing.waspang.verify', [...$args, 'rekon']);
        $this->post($rekon, ['confirmed' => 1])->assertSessionHasErrors('closing');
        $this->get(route('closing.waspang.index'))->assertOk()->assertSee('Generate BAUT dan LACT final');

        $photo = UploadedFile::fake()->image('otdr.jpg', 160, 140);
        $bytes = file_get_contents($photo->getPathname());
        Storage::disk('public')->put('test/otdr.jpg', $bytes);
        $evidence = DB::table('pt2_evidences')->insertGetId([
            'pt2_lop_id' => $lop, 'pt2_project_id' => $project, 'stage' => 'finishing', 'evidence_type' => 'redaman_port',
            'file_path' => 'test/otdr.jpg', 'status' => 'approved',
        ]);
        $this->post(route('admin.pt2.baut.generate', $lop), [
            'photo_slots' => json_encode(['otdr' => ['evidence_id' => $evidence, 'caption' => 'OTDR UNTSEL']]),
        ])->assertRedirect(route('closing.show', $args))->assertSessionHasNoErrors();
        $baut = DB::table('baut_generates')->where('pt2_lop_id', $lop)->first();
        Storage::disk('public')->delete('test/otdr.jpg');
        $this->get(route('admin.pt2.lact.editor', $lop))->assertOk()->assertSee('Foto Lampiran BAUT')->assertSee('OTDR UNTSEL');
        $this->post(route('admin.pt2.lact.generate', $lop), [
            'baut_source_id' => $baut->id_baut_generate,
        ])->assertRedirect(route('closing.show', $args))->assertSessionHasNoErrors();
        $lact = DB::table('lact_generates')->where('pt2_lop_id', $lop)->first();

        foreach ([$baut, $lact] as $record) {
            $word = new \ZipArchive;
            $this->assertTrue($word->open(Storage::disk('public')->path($record->generated_file_path)));
            $this->assertStringContainsString('OTDR UNTSEL', $word->getFromName('word/document.xml'));
            $matchingImage = false;
            for ($index = 0; $index < $word->numFiles; $index++) {
                if (str_starts_with($word->getNameIndex($index), 'word/media/') && $word->getFromIndex($index) === $bytes) {
                    $matchingImage = true;
                    break;
                }
            }
            $word->close();
            $this->assertTrue($matchingImage);
        }
        $this->post($rekon, ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lop_closings', ['pt2_lop_id' => $lop, 'rekon_by' => $reviewer->getKey()]);
    }

    public function test_go_deploy_sla_starts_at_first_boq_match_and_freezes_at_golive(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(10, 0));
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $lop = $this->importIhld($admin, "SLA-PT3,LOP SLA Kupang,KUPANG\n")->lop;
        $show = route('pt3.preparation.show', $lop);
        $upload = route('pt3.preparation.upload', $lop);

        $this->assertNull($lop->preparation()->value('go_deploy_started_at'));
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->actingAs($admin)->get($show)->assertOk()->assertSee('BOQ cocok dengan ID IHLD');
        $this->post($upload, ['category' => 'survey'])->assertSessionHasErrors('file');
        $this->assertSame('2026-12-01 10:00:00', $lop->preparation()->firstOrFail()->go_deploy_started_at->toDateTimeString());

        $this->travel(2)->days();
        $file = fn () => UploadedFile::fake()->create('survey.pdf', 20, 'application/pdf');
        $this->post($upload, ['category' => 'survey', 'file' => $file()])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-01 10:00:00', $lop->preparation()->firstOrFail()->go_deploy_started_at->toDateTimeString());

        $this->travel(1)->days();
        $this->post($upload, ['category' => 'perizinan', 'file' => $file()])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()
            ->assertSee('SLA Go Deploy · 35 hari')->assertSee('Sisa 32 hari')->assertSee('05 Jan 2027');

        $lop->update(['status_progress' => 'golive', 'is_golive' => true, 'golive_at' => '2027-01-05 21:00:00']);
        $this->travelTo(now()->setDate(2027, 1, 25));
        $this->actingAs($admin)->get($show)->assertOk()->assertSee('Tepat waktu · 35/35 hari');
    }

    public function test_pt3_word_documents_use_scoped_approved_photos_and_require_completed_ut(): void
    {
        (require database_path('migrations/2026_12_13_110000_create_lop_closings_table.php'))->up();
        (require database_path('migrations/2026_12_13_121000_add_baut_reconciliation_to_lop_closings.php'))->up();
        (require database_path('migrations/2026_12_13_122000_create_pt3_closing_documents_table.php'))->up();
        (require database_path('migrations/2026_12_13_123000_record_baut_attachments_for_lact.php'))->up();
        $admin = $this->account('admin_tif');
        $waspang = $this->account('waspang_tif', 'KUPANG');
        $waspang->update(['area_id' => 3, 'region' => 'BALNUS']);
        $otherBranch = $this->account('waspang_tif', 'MATARAM');
        $otherBranch->update(['area_id' => 3, 'region' => 'BALNUS']);
        $mitra = $this->account('waspang');
        $lop = $this->importIhld($admin, "WORD-PT3,LOP Contoh Word,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $lop->update(['status_progress' => 'golive', 'is_golive' => true, 'golive_at' => '2026-12-01 14:00:00']);
        $lop->boqItems()->update(['quantity_actual' => 12]);
        $case = DB::table('lop_closings')->insertGetId([
            'lop_id' => $lop->getKey(), 'request_at' => now(), 'appointment_at' => now(), 'ct_at' => now(),
        ]);
        $args = [$lop->getKey(), 'baut'];
        $edit = route('closing.pt3.word.edit', $args);
        $save = route('closing.pt3.word.save', $args);
        $download = route('closing.pt3.word.download', $args);
        $picker = route('closing.pt3.word.evidence', $lop);
        $this->actingAs($waspang)->get($edit)->assertNotFound();
        $this->getJson($picker)->assertNotFound();
        $this->get(route('closing.show', ['pt3', $lop->getKey()]))->assertOk()->assertDontSee('Generate BAUT');

        DB::table('lop_closings')->where('id', $case)->update(['ut_at' => now()]);
        $this->actingAs($mitra)->get($edit)->assertForbidden();
        $this->actingAs($otherBranch)->get($edit)->assertNotFound();
        $this->actingAs($admin)->get($edit)->assertForbidden();
        $this->actingAs($waspang)->get($edit)->assertOk()->assertSee('Generate BAUT PT3')->assertSee('Pilih Eviden')
            ->assertSee('Galeri Eviden Disetujui')->assertSee('BOQ LOP')->assertSee('M-CABLE')
            ->assertSee('data-attachment="ut"', false)->assertSee('data-attachment="opm"', false)
            ->assertSee('data-attachment="otdr"', false)->assertSee('data-attachment="mancore"', false)
            ->assertViewHas('boq', fn ($items) => $items->contains(fn ($item) => $item->designator === 'M-CABLE'
                && (float) $item->quantity_plan === 10.0 && (float) $item->quantity_actual === 12.0));
        $this->get(route('closing.show', ['pt3', $lop->getKey()]))->assertOk()->assertSee('Generate LACT');

        $evidenceFile = UploadedFile::fake()->image('tiang.jpg', 200, 220);
        Storage::disk('public')->put('evidences/word-ti-ang.jpg', file_get_contents($evidenceFile->getRealPath()));
        $evidence = [
            'project_id' => $lop->project_id, 'lop_id' => $lop->getKey(), 'stage' => 'instalasi',
            'evidence_type' => 'before', 'file_path' => 'evidences/word-ti-ang.jpg', 'status' => 'approved',
            'description' => 'Foto tiang pertama',
        ];
        $valid = DB::table('evidences')->insertGetId($evidence);
        $rejected = DB::table('evidences')->insertGetId(array_replace($evidence, ['status' => 'rejected']));
        $outsideLop = DB::table('lops')->insertGetId(['project_id' => $lop->project_id, 'lop_name' => 'LOP lain']);
        $foreign = DB::table('evidences')->insertGetId(array_replace($evidence, ['lop_id' => $outsideLop]));
        DB::table('evidences')->insert(array_replace($evidence, ['lop_id' => null]));
        $this->getJson($picker.'?search=tiang')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $valid);

        $fields = [
            'project' => 'Jaringan <Area> & Layanan', 'mitra' => 'PT Telkom Akses', 'place' => 'Kupang',
            'date' => '2026-12-13', 'contract' => 'Kontrak A-01', 'number' => 'UT-113',
            'notes' => 'Pemeriksaan fisik selesai.',
        ];
        foreach ([$rejected, $foreign] as $notAllowed) {
            $this->postJson($save, [
                'intent' => 'draft', 'revision' => 0, 'fields' => $fields,
                'photos' => [['category' => 'work', 'evidence_id' => $notAllowed]],
            ])->assertUnprocessable()->assertJsonValidationErrors('photos');
        }
        $this->post($save, [
            'intent' => 'draft', 'revision' => 0, 'fields' => $fields,
            'photos' => [['category' => 'otdr', 'caption' => 'Hasil OTDR tambahan',
                'file' => UploadedFile::fake()->image('otdr.png', 300, 160)]],
        ])->assertRedirect($edit)->assertSessionHasNoErrors();
        $record = Pt3ClosingDocument::where('kind', 'baut')->sole();
        $upload = $record->photos[0];
        Storage::disk('local')->assertExists($upload['path']);
        $this->get(route('closing.pt3.word.photo', [...$args, $upload['id']]))->assertOk();
        $this->get($download)->assertNotFound();
        $resultList = route('result-files.index', 'baut');
        $resultArgs = ['baut', 'pt3', $record->getKey()];
        $this->get($resultList)->assertOk()->assertSee('Result File')->assertSee('Berkas LACT')->assertDontSee('LOP Contoh Word');
        $this->get(route('result-files.show', $resultArgs))->assertNotFound();

        $this->post($save, [
            'intent' => 'generate', 'revision' => 1, 'fields' => $fields,
            'photos' => [
                ['category' => 'pole', 'caption' => 'Tiang pertama', 'evidence_id' => $valid],
                ['category' => 'pole', 'caption' => 'Tiang berikutnya', 'evidence_id' => $valid],
                ['category' => 'otdr', 'caption' => 'Hasil OTDR tambahan', 'retained' => $upload['id']],
                ['category' => 'opm_form', 'caption' => 'Form data OPM per port', 'evidence_id' => $valid],
                ['category' => 'abd', 'caption' => 'Lembar ABD', 'evidence_id' => $valid],
            ],
        ])->assertRedirect(route('closing.pt3.word.edit', [...$args, 'autodownload' => 1]))->assertSessionHasNoErrors();
        $bautPath = $record->refresh()->generated_path;
        $this->assertWordContents($bautPath, ['BERITA ACARA UJI TERIMA', 'Tiang pertama', 'Hasil OTDR tambahan', 'M-CABLE', 'Rekon']);
        $this->get($download)->assertDownload('BAUT-word-pt3.docx');
        $this->get($resultList)->assertOk()->assertSee('LOP Contoh Word')->assertSee('Unduh Word');
        $this->get(route('result-files.show', $resultArgs))->assertOk()->assertSee('LOP Contoh Word')->assertSee('Pratinjau dokumen Word');
        $this->get(route('result-files.file', $resultArgs))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->postJson($save, ['intent' => 'draft', 'revision' => 1, 'fields' => $fields])
            ->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertSame($bautPath, $record->fresh()->generated_path);
        $this->actingAs($otherBranch)->get($download)->assertNotFound();
        $this->get($resultList)->assertOk()->assertDontSee('LOP Contoh Word');
        $this->get(route('result-files.show', $resultArgs))->assertNotFound();
        $this->get(route('result-files.file', $resultArgs))->assertNotFound();
        $this->actingAs($admin)->get($download)->assertDownload('BAUT-word-pt3.docx');
        $this->get(route('result-files.file', [...$resultArgs, 'download' => 1]))->assertDownload('BAUT-word-pt3.docx');
        $this->get(route('closing.admin.index', ['tab' => 'history']))->assertOk()->assertSee('Dokumen Word');

        $lactSave = route('closing.pt3.word.save', [$lop->getKey(), 'lact']);
        $lactEdit = route('closing.pt3.word.edit', [$lop->getKey(), 'lact']);
        $lactFields = $fields + [
            'signer_mitra' => 'Waspang Pengujian', 'nik_waspang' => '0001234', 'position_mitra' => 'Pengawas Mitra',
            'ct_specification' => 'completed', 'ct_ut' => 'eligible',
            'redesign' => 'Penyesuaian rute kabel.', 'redesign_date' => '2026-12-10', 'redesign_ports' => '16',
        ];
        $order = array_column($record->fresh()->generated_photos, 'id');
        [$order[0], $order[1]] = [$order[1], $order[0]];
        $this->actingAs($waspang)->get($lactEdit)->assertOk()->assertSee('Foto Lampiran BAUT')
            ->assertSee('data-photo-grid', false)->assertSee('name="photo_order[]"', false)
            ->assertSee('Kelayakan diajukan Uji Terima')
            ->assertViewHas('photos', fn (array $photos) => count($photos) === 5 && filled($photos[0]['preview']));
        $this->actingAs($waspang)->postJson($lactSave, [
            'intent' => 'generate', 'revision' => 0, 'fields' => $fields,
            'baut_signature' => hash('sha256', $bautPath),
            'photos' => [['category' => 'work', 'caption' => 'Lampiran CT', 'evidence_id' => $valid]],
        ])->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->postJson($lactSave, [
            'intent' => 'generate', 'revision' => 0, 'fields' => $fields,
            'baut_signature' => hash('sha256', $bautPath), 'photo_order' => [$order[0]],
        ])->assertUnprocessable()->assertJsonValidationErrors('photo_order');
        $this->post($lactSave, [
            'intent' => 'draft', 'revision' => 0, 'fields' => $lactFields,
            'baut_signature' => hash('sha256', $bautPath), 'photo_order' => $order,
        ])->assertSessionHasNoErrors();
        $this->get($lactEdit)->assertViewHas('photos', fn (array $photos) => array_column($photos, 'retained') === $order);
        $this->actingAs($waspang)->post($lactSave, [
            'intent' => 'generate', 'revision' => 1, 'fields' => $lactFields,
            'baut_signature' => hash('sha256', $bautPath), 'photo_order' => $order,
        ])->assertSessionHasNoErrors();
        $lactPath = Pt3ClosingDocument::where('kind', 'lact')->sole()->generated_path;
        $this->assertWordContents($lactPath, [
            'LAPORAN COMMISSIONING TEST', 'DRM', 'ACTUAL', 'TAMBAH', 'KURANG',
            'Waspang Pengujian', '0001234', 'dapat diterima dan layak',
            'Tiang pertama', 'Hasil OTDR tambahan', 'DATA PENGUKURAN OPM', 'AS BUILT DRAWING',
            'BERITA ACARA LAPANGAN REDESIGN', 'Penyesuaian rute kabel.',
        ]);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($lactPath)));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertLessThan(strpos($xml, 'Tiang pertama'), strpos($xml, 'Tiang berikutnya'));
        $this->assertStringContainsString('w:orient="landscape"', $xml);
        $this->assertStringNotContainsString('w:br w:type="page"', $xml);
        $this->get(route('closing.pt3.word.download', [$lop->getKey(), 'lact']))->assertDownload('LACT-word-pt3.docx');
        $this->get(route('result-files.index', ['kind' => 'lact', 'search' => 'WORD-PT3']))->assertOk()->assertSee('LOP Contoh Word');
        DB::table('pt3_closing_documents')->where('id', $record->getKey())
            ->update(['generated_photos' => null, 'updated_at' => $record->generated_at]);
        $legacySignature = null;
        $this->get($lactEdit)->assertOk()->assertViewHas('bautSignature', function ($signature) use (&$legacySignature): bool {
            $legacySignature = $signature;

            return filled($signature);
        })->assertViewHas('photos', fn (array $photos) => array_column($photos, 'retained') === $order);
        $this->post($lactSave, [
            'intent' => 'generate', 'revision' => 2, 'fields' => $fields,
            'baut_signature' => $legacySignature, 'photo_order' => $order,
        ])->assertSessionHasNoErrors();
        $this->assertWordContents(Pt3ClosingDocument::where('kind', 'lact')->sole()->generated_path, [
            'Tiang pertama', 'Tiang berikutnya', 'Hasil OTDR tambahan',
        ]);
        $this->assertDatabaseHas('lop_closings', ['id' => $case, 'lact_at' => null, 'rekon_at' => null]);
    }

    public function test_result_files_use_branch_scope_and_keep_pt2_and_untsel_separate(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE baut_generates (id_baut_generate INTEGER PRIMARY KEY, pt2_lop_id INTEGER,
                status TEXT, generated_file_path TEXT, generated_at TEXT);
            CREATE TABLE lact_generates (id_lact_generate INTEGER PRIMARY KEY, pt2_lop_id INTEGER,
                status TEXT, generated_file_path TEXT, generated_at TEXT);
        SQL);
        $admin = $this->account('admin_tif');
        $otherArea = $this->account('admin_tif');
        $otherArea->update(['area_id' => 4]);
        $waspang = $this->account('waspang_tif', 'KUPANG');
        $waspang->update(['area_id' => 3, 'region' => 'BALNUS']);
        $mitra = $this->account('waspang');
        $records = [];
        foreach ([
            ['Kupang Reguler', 'KUPANG', 'PT 2', 'final'],
            ['Mataram Reguler', 'MATARAM', 'PT 2', 'final'],
            ['Kupang Untsel', 'KUPANG', 'PT 2 UNTSEL', 'final'],
            ['Kupang Draft', 'KUPANG', 'PT 2', 'draft'],
        ] as [$name, $branch, $program, $status]) {
            $project = DB::table('pt2_projects')->insertGetId(['program' => $program, 'branch' => $branch]);
            $lop = DB::table('pt2_lops')->insertGetId(['pt2_project_id' => $project, 'lop_name' => $name, 'id_ihld' => str_replace(' ', '-', $name)]);
            foreach (['baut', 'lact'] as $kind) {
                $path = "{$kind}/example-{$lop}.docx";
                Storage::disk('public')->put($path, 'Contoh dokumen');
                $records[$kind][$name] = DB::table($kind.'_generates')->insertGetId([
                    'pt2_lop_id' => $lop, 'status' => $status, 'generated_file_path' => $path, 'generated_at' => now(),
                ]);
            }
        }

        $regular = route('result-files.index', ['kind' => 'baut', 'category' => 'pt2']);
        $untsel = route('result-files.index', ['kind' => 'lact', 'category' => 'pt2_untsel']);
        $outside = route('result-files.file', ['baut', 'pt2', $records['baut']['Mataram Reguler']]);
        $file = route('result-files.file', ['lact', 'pt2_untsel', $records['lact']['Kupang Untsel'], 'download' => 1]);
        $this->actingAs($waspang)->get($regular)->assertOk()->assertSee('Kupang Reguler')
            ->assertDontSee('Mataram Reguler')->assertDontSee('Kupang Untsel')->assertDontSee('Kupang Draft');
        $this->get($untsel)->assertOk()->assertSee('Kupang Untsel')->assertDontSee('Kupang Reguler');
        $this->get($outside)->assertNotFound();
        $this->get($file)->assertDownload('LACT-kupang-untsel.docx');
        $this->get(route('result-files.file', ['lact', 'pt2', $records['lact']['Kupang Untsel']]))->assertNotFound();
        $this->actingAs($admin)->get($regular)->assertOk()->assertSee('Kupang Reguler')->assertSee('Mataram Reguler');
        $this->actingAs($otherArea)->get($file)->assertNotFound();
        $this->actingAs($mitra)->get($regular)->assertForbidden();
    }

    private function assertWordContents(string $path, array $contents): void
    {
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open(Storage::disk('local')->path($path)));
        $xml = $archive->getFromName('word/document.xml');
        $this->assertIsString($xml);
        $this->assertNotFalse(simplexml_load_string($xml));
        foreach ($contents as $text) {
            $this->assertStringContainsString($text, $xml);
        }
        $this->assertGreaterThan(1, substr_count($xml, '<v:imagedata '));
        $archive->close();
    }

    public function test_waspang_pt3_inbox_opens_lop_timeline_and_boq_without_loading_other_lops(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE project_stages ADD COLUMN is_pause_type BOOL DEFAULT 0;
            ALTER TABLE project_stages ADD COLUMN is_terminal BOOL DEFAULT 0;
            CREATE TABLE lop_kronologis (id INTEGER PRIMARY KEY, project_id INTEGER, lop_id INTEGER,
                permit_category_id INTEGER, event_date TEXT, note TEXT, created_at TEXT, created_by INTEGER, stage_code TEXT);
        SQL);
        (require database_path('migrations/2026_09_10_140000_create_boq_survey_rounds_tables.php'))->up();
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $lop = $this->importIhld($admin, "MODAL-PT3,LOP Modal Kupang,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        DB::table('project_stages')->insert(['code' => 'instalasi', 'label' => 'Instalasi', 'sequence' => 7]);
        $lop->refresh()->advanceStage('instalasi', $reviewer->getKey());
        $sibling = DB::table('lops')->insertGetId(['project_id' => $lop->project_id, 'lop_name' => 'LOP Cabang Lain', 'branch' => 'MATARAM']);
        foreach ([[$lop->getKey(), 'Aktivitas LOP pilihan'], [$sibling, 'Aktivitas LOP lain'], [null, 'Aktivitas tanpa identitas LOP']] as [$target, $title]) {
            DB::table('project_activity_logs')->insert([
                'project_id' => $lop->project_id, 'lop_id' => $target,
                'activity_type' => 'update_kronologi', 'title' => $title, 'created_at' => now(),
            ]);
        }
        DB::table('boq_items')->insert([
            'project_id' => $lop->project_id, 'lop_id' => $sibling, 'designator' => 'BOQ-CABANG-LAIN', 'quantity_plan' => 25,
        ]);
        $timeline = route('pt3.preparation.timeline', $lop);
        $boq = route('pt3.preparation.boq', $lop);

        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()->assertSee('Timeline')->assertSee('View BOQ');
        $this->get($timeline)->assertOk()->assertSee('Timeline Project')->assertSee('Durasi per Tahap')->assertSee('Aktivitas LOP pilihan')
            ->assertDontSee('Aktivitas LOP lain')->assertDontSee('Aktivitas tanpa identitas LOP')->assertDontSee('<html', false);
        $this->get($boq)->assertOk()->assertSee('BOQ Plan')->assertSee('M-CABLE')->assertDontSee('BOQ-CABANG-LAIN');

        foreach ([1 => 'completed', 2 => 'completed', 3 => 'in_progress'] as $number => $status) {
            $round = DB::table('boq_survey_rounds')->insertGetId(['lop_id' => $lop->getKey(), 'round_number' => $number, 'status' => $status]);
            DB::table('boq_survey_round_items')->insert([
                'boq_survey_round_id' => $round, 'designator' => "SURVEY-{$number}", 'quantity_plan' => 10, 'quantity_survey' => 12,
            ]);
        }
        $this->get($boq)->assertOk()->assertSee('BOQ Survey Tahap 2')->assertSee('Volume Survey')->assertSee('SURVEY-2')
            ->assertDontSee('SURVEY-1')->assertDontSee('SURVEY-3');

        $outside = $this->account('waspang_tif', 'MATARAM');
        $this->actingAs($outside)->get($timeline)->assertNotFound();
        $this->get($boq)->assertNotFound();
        $this->actingAs($admin)->get($timeline)->assertForbidden();
    }

    public function test_waspang_pt2_and_untsel_inboxes_open_scoped_timeline_and_boq_modals(): void
    {
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $reviewer->update(['area_id' => 3, 'region' => 'BALNUS']);
        $location = DB::table('ihld_locations')->where('area_id', 3)->where('branch', 'KUPANG')->value('id');

        foreach (['pt2' => 'PT 2', 'pt2_untsel' => 'PT 2 UNTSEL'] as $category => $program) {
            $project = DB::table('pt2_projects')->insertGetId(['program' => $program, 'project_name' => "Modal {$program}", 'created_at' => now()]);
            $lop = DB::table('pt2_lops')->insertGetId([
                'pt2_project_id' => $project, 'id_ihld' => "MODAL-{$category}", 'lop_name' => "LP {$program}", 'branch' => 'KUPANG',
                'status_progress' => 'survey', 'created_at' => now(),
            ]);
            DB::table('lop_ihld_metadata')->insert(['pt2_lop_id' => $lop, 'ihld_location_id' => $location]);
            DB::table('pt2_boq_items')->insert(['pt2_lop_id' => $lop, 'designator' => "BOQ-{$category}", 'quantity_plan' => 10]);
            DB::table('pt2_boq_items')->insert(array_map(fn (int $item) => [
                'pt2_lop_id' => $lop, 'designator' => "ITEM-TAMBAHAN-{$item}", 'quantity_plan' => 1,
            ], range(1, 25)));

            $timeline = route('waspang-tif.pt2.timeline', $lop);
            $boq = route('waspang-tif.pt2.boq', $lop);
            $this->actingAs($reviewer)->get(route('pt3.preparation.index', ['category' => $category]))
                ->assertOk()->assertSee('Timeline')->assertSee('View BOQ');
            $this->get($timeline)->assertOk()->assertSee("Timeline Project {$program}")->assertDontSee('<html', false);
            $this->get($boq)->assertOk()->assertSee('BOQ Plan')->assertSee("BOQ-{$category}")->assertSee('data-modal-pagination');
            $this->get(route('waspang-tif.pt2.boq', ['lop' => $lop, 'page' => 2]))
                ->assertOk()->assertSee('ITEM-TAMBAHAN-25')->assertDontSee("BOQ-{$category}");

            $this->actingAs($this->account('waspang_tif', 'MATARAM'))->get($timeline)->assertNotFound();
            $this->get($boq)->assertNotFound();
        }
    }

    public function test_preparation_review_displays_only_material_delivery_and_mos(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $mitra = $this->account('waspang');
        $lop = $this->importIhld($admin, "PREP-REVIEW,LOP Review Persiapan,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->actingAs($reviewer)->post(route('pt3.preparation.assign', $lop), ['mitra_id' => $mitra->getKey()])
            ->assertSessionHasNoErrors();

        foreach ([
            ['material_delivery', 'material_delivery', 'material-delivery-current.jpg'],
            ['persiapan', 'mos', 'mos-current.jpg'],
            ['persiapan_instalasi', 'barang_tiba', 'barang-tiba-lama.jpg'],
            ['persiapan', 'perizinan', 'izin-lama.jpg'],
            ['perizinan', 'ba_kp', 'ba-kp-lama.pdf'],
        ] as [$stage, $type, $path]) {
            DB::table('evidences')->insert([
                'lop_id' => $lop->getKey(), 'project_id' => $lop->project_id, 'stage' => $stage,
                'evidence_type' => $type, 'file_path' => $path, 'status' => 'pending',
            ]);
        }

        $this->get(route('admin.evidences.review.project', $lop->project_id))->assertOk()
            ->assertSee('material-delivery-current.jpg')->assertSee('mos-current.jpg')
            ->assertDontSee('Riwayat Eviden Persiapan')->assertDontSee('barang-tiba-lama.jpg')
            ->assertDontSee('izin-lama.jpg')->assertDontSee('ba-kp-lama.pdf');
        $this->assertDatabaseCount('evidences', 5);
    }

    public function test_installation_review_lists_and_searches_designators_before_opening_photos(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $mitra = $this->account('waspang');
        $lop = $this->importIhld($admin, "INSTALL-LIST,LOP Review Instalasi,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->actingAs($reviewer)->post(route('pt3.preparation.assign', $lop), ['mitra_id' => $mitra->getKey()])
            ->assertSessionHasNoErrors();

        $itemId = DB::table('boq_items')->insertGetId([
            'lop_id' => $lop->getKey(), 'project_id' => $lop->project_id,
            'designator' => 'M-CLAMP', 'item_name' => 'Clamp Kabel', 'unit' => 'pcs', 'quantity_plan' => 2,
        ], 'id_boq');
        DB::unprepared(<<<'SQL'
            CREATE TABLE boq_survey_rounds (id INTEGER PRIMARY KEY, lop_id INTEGER, status TEXT, round_number INTEGER);
            ALTER TABLE evidences ADD COLUMN boq_item_id INTEGER;
        SQL);
        DB::table('evidences')->insert([
            'lop_id' => $lop->getKey(), 'project_id' => $lop->project_id, 'boq_item_id' => $itemId,
            'stage' => 'instalasi', 'evidence_type' => 'progress_boq', 'file_path' => 'clamp-review.jpg', 'status' => 'pending',
        ]);

        $url = route('admin.evidences.review.instalasi', $lop->project_id);
        $this->get($url)->assertOk()->assertSee('M-CABLE')->assertSee('M-CLAMP')
            ->assertSee($url.'?boq_item='.$itemId.'#installation-item-'.$itemId, false)
            ->assertDontSee('Tampilkan')->assertDontSee('clamp-review.jpg');
        $this->get($url.'?boq_item='.$itemId)->assertOk()->assertSee('M-CABLE')->assertSee('clamp-review.jpg');
        $this->get($url.'?designator=clamp+kabel')->assertOk()->assertSee('M-CLAMP')
            ->assertSee('clamp-review.jpg')->assertDontSee('M-CABLE');
        $this->get($url.'?designator=M-CLAMP')->assertOk()->assertSee('Clamp Kabel')->assertDontSee('M-CABLE');
        $this->get($url.'?designator=tidak-cocok')->assertOk()->assertSee('Tidak ada designator yang cocok');
    }

    public function test_golive_approval_tabs_ignore_old_preparation_evidence_and_count_active_evidence(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $mitra = $this->account('waspang');
        $lop = $this->importIhld($admin, "GOLIVE-REVIEW,LOP GoLive Review,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->actingAs($reviewer)->post(route('pt3.preparation.assign', $lop), ['mitra_id' => $mitra->getKey()])
            ->assertSessionHasNoErrors();
        DB::table('project_stages')->insert(['code' => 'golive', 'label' => 'GoLive', 'sequence' => 11]);
        $lop->update(['status_progress' => 'golive', 'is_golive' => true]);

        foreach ([
            ['material_delivery', 'material_delivery', 'approved'],
            ['persiapan', 'mos', 'pending'],
            ['persiapan', 'barang_tiba', 'pending'],
            ['persiapan', 'perizinan', 'pending'],
        ] as [$stage, $type, $status]) {
            DB::table('evidences')->insert([
                'lop_id' => $lop->getKey(), 'project_id' => $lop->project_id, 'stage' => $stage,
                'evidence_type' => $type, 'file_path' => $type.'.jpg', 'status' => $status,
            ]);
        }

        $active = route('admin.evidences.approval', ['status_filter' => 'active']);
        $complete = route('admin.evidences.approval', ['status_filter' => 'complete']);
        $this->get($active)->assertOk()->assertSee('LOP GoLive Review')->assertSee('Perlu Review')
            ->assertViewHas('tabCounts', ['pending' => 0, 'active' => 1, 'complete' => 0]);
        $this->get($complete)->assertOk()->assertDontSee('LOP GoLive Review');

        DB::table('evidences')->where('lop_id', $lop->getKey())->where('evidence_type', 'mos')->update(['status' => 'approved']);

        $this->get($active)->assertOk()->assertDontSee('LOP GoLive Review');
        $this->get($complete)->assertOk()->assertSee('LOP GoLive Review')->assertSee('Lihat Detail')
            ->assertDontSee('Perlu Review')
            ->assertViewHas('tabCounts', ['pending' => 0, 'active' => 0, 'complete' => 1])
            ->assertViewHas('projects', fn ($projects) => (int) $projects->first()->pending_evidence_count === 0
                && (int) $projects->first()->approved_evidence_count === 2);
        $this->assertSame(2, DB::table('evidences')->where('lop_id', $lop->getKey())->where('status', 'pending')->count());
    }

    public function test_boq_auto_queues_review_and_first_delivery_evidence_advances_assigned_lop(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $outside = $this->account('waspang_tif', 'MATARAM');
        $mitra = $this->account('waspang');
        $mitra->update(['mitra_name' => 'PT Fiber Kupang']);
        $otherMitra = $this->account('waspang');
        $lop = $this->importIhld($admin, "001-LOP,LOP Kupang,KUPANG\n")->lop;
        $id = $lop->getKey();
        $show = route('pt3.preparation.show', $id);
        $assign = route('pt3.preparation.assign', $id);
        $review = route('pt3.preparation.review', $id);
        $verifyModal = route('pt3.preparation.action-form', [$id, 'review']);
        $assignModal = route('pt3.preparation.action-form', [$id, 'assign']);
        $upload = route('waspang.evidence.upload', $lop->project_id);

        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()->assertDontSee('LOP Kupang');
        $this->post($assign, ['mitra_id' => $mitra->getKey()])->assertNotFound();
        $this->assertSame('inisiasi', $lop->fresh()->status_progress);

        $this->uploadBoq($admin, $lop->id_ihld, 0);
        $this->assertSame('inisiasi', $lop->fresh()->status_progress);
        $this->actingAs($admin)->getJson(route('dashboard', ['category' => 'PT 3', 'detail' => 'boq_ready']))
            ->assertOk()->assertJsonPath('count', 0);
        $this->get(route('admin.data-ihld'))->assertViewHas('stats', fn ($stats) => $stats['boq_ready'] === 0);
        $this->get(route('program.pt3'))->assertSee('BOQ belum siap');
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->assertSame('go_deploy', $lop->fresh()->status_progress);
        $this->getJson(route('dashboard', ['category' => 'PT 3', 'detail' => 'boq_ready']))
            ->assertOk()->assertJsonPath('count', 1);
        $this->get(route('admin.data-ihld'))->assertViewHas('stats', fn ($stats) => $stats['boq_ready'] === 1);
        $this->assertDatabaseHas('pt3_preparations', ['lop_id' => $id, 'review_status' => 'pending', 'drm_at' => null]);
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $this->assertSame(1, $lop->stageHistories()->where('stage_code', 'go_deploy')->count());

        $this->actingAs($outside)->get(route('pt3.preparation.index'))->assertOk()->assertDontSee('LOP Kupang');
        $this->get($verifyModal)->assertNotFound();
        $this->get($assignModal)->assertNotFound();
        $this->post($assign, ['mitra_id' => $mitra->getKey()])->assertNotFound();
        $this->post($review, ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($admin)->post($review, ['decision' => 'approve'])->assertForbidden();
        $this->get($verifyModal)->assertForbidden();

        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()->assertSee('LOP Kupang')
            ->assertSee('Aksi LOP')->assertSee('Verifikasi Go Deploy')->assertSee('Assign Mitra');
        $this->get($verifyModal)->assertOk()->assertSee('NDE Penunjukan Mitra')->assertSee('Setujui Go Deploy');
        $this->get($assignModal)->assertOk()->assertSee('Cari Mitra')->assertSee('PT Fiber Kupang')
            ->assertSee('Penugasan sekaligus menyetujui Go Deploy.');
        $this->get($show)->assertOk()->assertSee('Setujui Go Deploy');
        $this->from($show)->post($review, ['decision' => 'return', 'note' => 'Periksa BOQ'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($assign, ['mitra_id' => $mitra->getKey()])->assertSessionHasErrors('preparation');
        $this->actingAs($admin)->from($show)->post(route('pt3.preparation.submit', $id))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->from($show)->post($assign, ['mitra_id' => $mitra->getKey()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('go_deploy', $lop->fresh()->status_progress);
        $this->assertDatabaseHas('pt3_preparations', ['lop_id' => $id, 'review_status' => 'assigned']);
        $this->get($show)->assertOk()->assertSee('PT Fiber Kupang');
        $this->get($assignModal)->assertStatus(409);
        $this->assertDatabaseHas('pro_assign', [
            'project_id' => $lop->project_id, 'waspang_id' => $mitra->getKey(), 'assigned_by' => $reviewer->getKey(),
        ]);

        $webReview = route('admin.evidences.review.project', $lop->project_id);
        $this->get(route('pt3.preparation.index'))->assertOk()->assertSee('Review Eviden Go Deploy');
        $this->get(route('admin.evidences.review.persiapan', $lop->project_id))->assertRedirect($webReview);
        $this->get($webReview)->assertOk()->assertSee('Eviden Material Delivery')
            ->assertSee('Eviden MoS (Material on Site)')->assertSee('Menunggu unggahan Mitra')
            ->assertSee('aria-label="Tahapan Go Deploy"', false)
            ->assertSee('rounded-full text-sm font-black text-white shadow-sm')
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Eviden Barang / Material Tiba');
        $this->actingAs($outside)->get($webReview)->assertForbidden();

        $this->actingAs($otherMitra)->post($upload)->assertForbidden();
        $this->actingAs($mitra)->from($show)->post($upload, [
            'stage' => 'material_delivery', 'evidence_type' => 'material_delivery',
            'photos' => [UploadedFile::fake()->create('invalid.pdf', 4, 'application/pdf')],
        ])->assertSessionHasErrors('photos.0');
        $this->assertSame('go_deploy', $lop->fresh()->status_progress);
        $mitraPreparation = route('waspang.projects.persiapan', $lop->project_id);
        DB::unprepared(<<<'SQL'
            CREATE TABLE boq_survey_rounds (id INTEGER PRIMARY KEY, lop_id INTEGER, status TEXT, round_number INTEGER);
            CREATE TABLE lop_kronologis (id INTEGER PRIMARY KEY, lop_id INTEGER, project_id INTEGER, event_date TEXT,
                stage_code TEXT, note TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE kendala_categories (id INTEGER PRIMARY KEY, name TEXT, is_active BOOL, sort_order INTEGER);
            CREATE TABLE lop_measurement_checks (id INTEGER PRIMARY KEY, lop_id INTEGER, item_key TEXT,
                is_not_applicable BOOL, evidence_id INTEGER, note TEXT, checked_by INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE lop_golive_submissions (id INTEGER PRIMARY KEY, lop_id INTEGER, submission_status TEXT,
                capture_valins_path TEXT, abd_valid4_path TEXT, kml_path TEXT, mancore_path TEXT,
                capture_valins_paths TEXT, abd_valid4_paths TEXT, kml_paths TEXT, mancore_paths TEXT, mancore_input_type TEXT,
                draft_saved_by INTEGER, draft_saved_at TEXT, fi_completed_at TEXT,
                submitted_by INTEGER, submitted_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE lop_golive_verifications (id INTEGER PRIMARY KEY, lop_id INTEGER);
            CREATE TABLE project_issues (id_project_issues INTEGER PRIMARY KEY, project_id INTEGER, lop_id INTEGER,
                stage_code TEXT, kendala_category_id INTEGER, user_id INTEGER, issue_type TEXT, description TEXT,
                photo_paths TEXT, status TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE evidence_revision_histories (id INTEGER PRIMARY KEY, project_id INTEGER, evidence_id INTEGER,
                stage TEXT, evidence_type TEXT, reviewed_by INTEGER, review_note TEXT, status TEXT, created_at TEXT, updated_at TEXT);
            ALTER TABLE evidences ADD COLUMN boq_item_id INTEGER;
            ALTER TABLE evidences ADD COLUMN review_note TEXT;
            ALTER TABLE boq_items ADD COLUMN actual_reason TEXT;
            ALTER TABLE designators ADD COLUMN progress_category TEXT;
        SQL);
        (require database_path('migrations/2026_12_12_100000_add_installation_slots_to_evidences.php'))->up();
        foreach (['instalasi' => 7, 'pengukuran' => 8, 'finishing' => 9, 'fi_ogp_golive' => 10] as $stage => $sequence) {
            DB::table('project_stages')->insertOrIgnore([
                'code' => $stage, 'label' => ucfirst($stage), 'sequence' => $sequence,
            ]);
        }
        $this->get(route('waspang.projects.show', $lop->project_id))->assertRedirect($mitraPreparation);
        $this->get($mitraPreparation)->assertOk()->assertSee('Step 1 · Persiapan Instalasi')
            ->assertSee('Eviden Material Delivery')->assertSee('Eviden MoS (Material on Site)')
            ->assertSee('Upload Eviden MoS')
            ->assertSee('aria-controls="evidence-panel-mos"', false)
            ->assertSee('id="evidence-panel-mos" x-show="open"', false)
            ->assertSee("openKendalaModal('persiapan_instalasi', 'MoS (Material on Site)')", false)
            ->assertSee("openKronologiModal('persiapan_instalasi', 'MoS (Material on Site)')", false)
            ->assertSee("openUploadModal('persiapan', 'mos'", false)
            ->assertDontSee('Step 1 · Persiapan</h1>', false)
            ->assertDontSee('4. Material Delivery')->assertDontSee('Lanjut Step 2 - Persiapan Instalasi');
        $category = DB::table('kendala_categories')->insertGetId(['name' => 'Material', 'is_active' => true]);
        $this->post(route('waspang.projects.issues.store', $lop->project_id), [
            'kendala_category_id' => $category, 'stage_code' => 'persiapan_instalasi', 'description' => 'Material tertunda.',
            'photos' => [UploadedFile::fake()->image('kendala.jpg')->size(10240)],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('project_issues', [
            'lop_id' => $id, 'stage_code' => 'persiapan_instalasi', 'description' => 'Material tertunda.',
        ]);
        $this->post(route('waspang.kronologi.store', $lop->project_id), [
            'stage_code' => 'persiapan_instalasi', 'event_date' => today()->toDateString(), 'note' => 'Material tiba.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('lop_kronologis', [
            'lop_id' => $id, 'stage_code' => 'persiapan_instalasi', 'note' => 'Material tiba.',
        ]);
        $this->get(route('waspang.projects.persiapan-instalasi', $lop->project_id))->assertForbidden();
        $this->post($upload, [
            'stage' => 'instalasi', 'evidence_type' => 'progress_boq',
            'photos' => [UploadedFile::fake()->image('foto.jpg')],
        ])->assertForbidden();

        $mosUpload = ['stage' => 'persiapan', 'evidence_type' => 'mos'];
        $this->post($upload, $mosUpload + ['photos' => [UploadedFile::fake()->create('mos.pdf', 4, 'application/pdf')]])
            ->assertSessionHasErrors('photos.0');
        $this->actingAs($otherMitra)->post($upload, $mosUpload + ['photos' => [UploadedFile::fake()->image('mos.jpg')]])
            ->assertForbidden();
        $this->actingAs($mitra);
        foreach (['foto.jpg', 'foto-kedua.jpg'] as $filename) {
            $this->post($upload, [
                'stage' => 'material_delivery', 'evidence_type' => 'material_delivery',
                'photos' => [UploadedFile::fake()->image($filename)],
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('material_delivery', $lop->fresh()->status_progress);
        }
        $this->assertSame(1, $lop->stageHistories()->where('stage_code', 'material_delivery')->count());
        $this->assertDatabaseHas('evidences', ['lop_id' => $id, 'stage' => 'material_delivery', 'status' => 'pending']);
        $this->get($mitraPreparation)->assertOk()->assertDontSee('Selesai Persiapan');
        $this->actingAs($reviewer)->get($webReview)->assertOk()->assertSee('Total 2 Foto');
        $this->actingAs($admin)->post(route('admin.evidences.approve', 1))->assertForbidden();
        $this->actingAs($mitra)->post(route('waspang.material-delivery.finish', $lop->project_id))->assertSessionHas('error');
        $this->assertSame('material_delivery', $lop->fresh()->status_progress);
        $this->get(route('waspang.projects.persiapan-instalasi', $lop->project_id))->assertRedirect($mitraPreparation);

        $installation = route('waspang.projects.instalasi', $lop->project_id);
        $finishPreparation = route('waspang.persiapan-instalasi.finish', $lop->project_id);
        $workEvidence = DB::table('evidences')->where('lop_id', $id);
        $this->get($installation)->assertForbidden();
        $this->post($upload, $mosUpload + ['photos' => [UploadedFile::fake()->image('mos.jpg')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evidences', ['lop_id' => $id, 'stage' => 'persiapan', 'evidence_type' => 'mos', 'status' => 'pending']);
        $mosFilePath = (clone $workEvidence)->where('evidence_type', 'mos')->value('file_path');
        Storage::disk('public')->assertExists($mosFilePath);
        $this->get($mitraPreparation)->assertOk()->assertSee('src="'.asset('storage/'.$mosFilePath).'"', false);
        $this->assertSame('instalasi', $lop->fresh()->status_progress);
        $this->get($installation)->assertOk();
        $this->post($upload, $mosUpload + ['photos' => [UploadedFile::fake()->image('mos-tambahan.jpg')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        foreach ($workEvidence->pluck('id_evidence') as $evidenceId) {
            $this->delete(route('waspang.evidence.delete', $evidenceId))->assertRedirect()->assertSessionHas('success');
        }
        $this->get($mitraPreparation)->assertOk()
            ->assertDontSee('href="'.$installation.'"', false)->assertSee('Upload Eviden (Deskripsi Opsional)');
        $this->get($installation)->assertForbidden();
        $this->post($finishPreparation)->assertForbidden();
        $this->post($upload, [
            'stage' => 'instalasi', 'evidence_type' => 'progress_boq',
            'photos' => [UploadedFile::fake()->image('pasang.jpg')],
        ])->assertForbidden();
        $this->post($upload, [
            'stage' => 'material_delivery', 'evidence_type' => 'material_delivery',
            'photos' => [UploadedFile::fake()->image('delivery-ulang.jpg')],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('instalasi', $lop->fresh()->status_progress);
        $deliveryId = (clone $workEvidence)->where('evidence_type', 'material_delivery')->value('id_evidence');

        $this->get($mitraPreparation)->assertOk()->assertSee('Upload Eviden MoS');
        $this->post($upload, $mosUpload + ['photos' => [UploadedFile::fake()->image('mos-ulang.jpg')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('instalasi', $lop->fresh()->status_progress);

        $this->get($mitraPreparation)->assertOk()
            ->assertSee('Persiapan Instalasi<span class="sr-only">. Menunggu review</span>', false)
            ->assertSee('href="'.$installation.'"', false)
            ->assertSee('aria-valuenow="0"', false)
            ->assertSee('fa-solid fa-clock');
        $this->get(route('waspang.inbox'))->assertOk()->assertSee('aria-valuenow="0"', false);
        $this->actingAs($reviewer)->get($webReview)->assertOk()
            ->assertSee('aria-label="Persiapan Instalasi. Menunggu review"', false)
            ->assertDontSee('aria-label="Persiapan Instalasi. Disetujui"', false);
        foreach (['pengukuran', 'golive'] as $page) {
            $this->get(route('admin.evidences.review.'.$page, $lop->project_id))->assertOk()
                ->assertSee('aria-label="Persiapan Instalasi. Menunggu review"', false);
        }

        $this->post(route('admin.evidences.approve', $deliveryId))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('instalasi', $lop->fresh()->status_progress);
        $this->actingAs($mitra)->get($installation)->assertOk();
        $this->actingAs($reviewer);
        $this->get($webReview)->assertOk()->assertSee('aria-label="Persiapan Instalasi. Menunggu review"', false);
        $mosId = (clone $workEvidence)->where('evidence_type', 'mos')->value('id_evidence');
        $this->post(route('admin.evidences.approve', $mosId))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('instalasi', $lop->fresh()->status_progress);
        $this->get($webReview)->assertOk()->assertSee('aria-label="Persiapan Instalasi. Disetujui"', false);
        $this->actingAs($mitra)->get($mitraPreparation)->assertOk()
            ->assertSee('Persiapan Instalasi<span class="sr-only">. Disetujui</span>', false)
            ->assertSee('href="'.$installation.'"', false)
            ->assertSee('aria-valuenow="25"', false);
        $this->get($installation)->assertOk();
        $this->delete(route('waspang.evidence.delete', $deliveryId))->assertSessionHas('error');
        $mosReplace = route('waspang.evidence.replace', $mosId);
        $this->post($mosReplace, ['file' => UploadedFile::fake()->image('mos-terkunci.jpg')])->assertForbidden();
        $this->post($upload, $mosUpload + ['photos' => [UploadedFile::fake()->image('mos-terkunci.jpg')]])->assertForbidden();
        $this->get(route('waspang.inbox'))->assertOk()->assertSee('aria-valuenow="25"', false);

        (clone $workEvidence)->where('evidence_type', 'mos')->update(['status' => 'rejected']);
        $this->get($mitraPreparation)->assertOk()
            ->assertSee('Persiapan Instalasi<span class="sr-only">. Eviden ditolak</span>', false)
            ->assertSee('href="'.$installation.'"', false);
        $this->get($installation)->assertOk();
        $this->actingAs($reviewer)->get($webReview)->assertOk()
            ->assertSee('aria-label="Persiapan Instalasi. Eviden ditolak"', false);

        $this->actingAs($mitra)->post($mosReplace, ['file' => UploadedFile::fake()->create('mos.pdf', 4, 'application/pdf')])
            ->assertSessionHasErrors('file');
        $this->post($mosReplace, ['file' => UploadedFile::fake()->image('mos-perbaikan.jpg')])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evidences', ['id_evidence' => $mosId, 'status' => 'pending', 'review_note' => null]);
        Storage::disk('public')->assertExists((clone $workEvidence)->where('id_evidence', $mosId)->value('file_path'));
        $this->get($installation)->assertOk();

        $measurement = route('waspang.projects.pengukuran', $lop->project_id);
        $finishing = route('waspang.projects.finishing', $lop->project_id);
        $measureUpload = ['stage' => 'pengukuran', 'evidence_type' => 'otdr'];
        $this->get($measurement)->assertForbidden();
        $this->post($upload, $measureUpload + ['photos' => [UploadedFile::fake()->image('otdr.jpg')]])->assertForbidden();
        $installationUpload = [
            'stage' => 'instalasi', 'evidence_type' => 'progress_boq',
            'boq_item_id' => DB::table('boq_items')->where('lop_id', $id)->value('id_boq'),
        ];
        $jsonHeaders = ['Accept' => 'application/json'];
        $this->post($upload, $installationUpload + [
            'photos' => [UploadedFile::fake()->image('terlalu-besar.jpg')->size(10241)],
        ], $jsonHeaders)->assertUnprocessable()
            ->assertJson(['errors' => ['photos.0' => ['Ukuran setiap berkas eviden maksimal 10 MB.']]]);
        $this->post($upload, $installationUpload + [
            'photos' => [UploadedFile::fake()->image('tanpa-metadata.jpg')],
        ], $jsonHeaders)->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        $this->post($upload, array_replace($installationUpload, [
            'boq_item_id' => 999999, 'photos' => [$this->installationPhoto()],
        ]), $jsonHeaders)->assertUnprocessable()->assertJsonValidationErrors('boq_item_id');
        $this->assertDatabaseMissing('evidences', ['lop_id' => $id, 'stage' => 'instalasi']);
        DB::table('designators')->where('designator', 'M-CABLE')->update(['progress_category' => 'TIANG']);
        DB::table('boq_items')->where('id_boq', $installationUpload['boq_item_id'])->update(['quantity_plan' => 3]);
        $this->get($installation)->assertOk()->assertSee('Tiang 1')->assertSee('Tiang 2')->assertSee('Tiang 3')
            ->assertSee('Unggah foto Tiang 2 Eviden Pemasangan')->assertSee('Wajib EXIF kamera')->assertSee('exif-js')
            ->assertSee('<meta name="impact-live-camera" content="required">', false)
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);
        $this->post($upload, $installationUpload + [
            'photos' => [$this->installationPhoto()],
        ], $jsonHeaders)->assertUnprocessable()->assertJsonValidationErrors('installation_unit');
        $this->post($upload, $installationUpload + [
            'photos' => [$this->installationPhoto()],
            'installation_unit' => 2, 'installation_phase' => 'before',
        ], $jsonHeaders)->assertUnprocessable()->assertJsonValidationErrors('installation_phase');
        $this->post($upload, $installationUpload + [
            'photos' => [$this->installationPhoto()->size(10240)],
            'quantity_actual' => 4,
            'installation_unit' => 1, 'installation_phase' => 'before',
        ], $jsonHeaders)->assertOk()->assertJson(['message' => 'Eviden Instalasi berhasil disimpan.']);
        $this->assertDatabaseHas('boq_items', ['id_boq' => $installationUpload['boq_item_id'], 'quantity_actual' => 4]);
        $this->assertDatabaseHas('evidences', ['lop_id' => $id, 'installation_unit' => 1, 'installation_phase' => 'before', 'status' => 'pending']);
        $this->assertSame('instalasi', $lop->fresh()->status_progress);
        $this->get($measurement)->assertForbidden();
        $firstPolePhoto = (clone $workEvidence)->where('installation_unit', 1)->where('installation_phase', 'before')->value('id_evidence');
        $poleReview = route('admin.evidences.review.instalasi', $lop->project_id);
        $resetPolePhoto = route('admin.evidences.reset', $firstPolePhoto);
        $this->actingAs($reviewer)->get($poleReview)
            ->assertOk()->assertSee('1/7 terunggah')->assertSee('Eviden Pemasangan')
            ->assertSee('Before')->assertSee('ID-'.$firstPolePhoto)
            ->assertSee('Bulk Approval (1)')->assertSee('Approve')->assertSee('Reject')
            ->assertSee('action="'.route('admin.evidences.approve', $firstPolePhoto).'"', false);
        $this->get($poleReview.'?foto=pending')->assertOk()->assertSee('Tiang 1')->assertDontSee('Tiang 2');
        $this->from($poleReview)->post(route('admin.evidences.reject', $firstPolePhoto), ['review_note' => 'Foto terlalu gelap.'])
            ->assertRedirect($poleReview)->assertSessionHas('success');
        $this->get($poleReview.'?foto=rejected')->assertOk()->assertSee('Foto terlalu gelap.')
            ->assertSee('Reset')->assertSee('action="'.$resetPolePhoto.'"', false)->assertDontSee('Tiang 2');
        $this->get($poleReview.'?foto=pending')->assertOk()->assertSee('Tidak ada foto yang menunggu review.');
        $this->actingAs($outside)->post($resetPolePhoto)->assertForbidden();
        $this->actingAs($reviewer)->from($poleReview)->post($resetPolePhoto)->assertRedirect($poleReview);
        $this->assertDatabaseHas('evidences', [
            'id_evidence' => $firstPolePhoto, 'status' => 'pending', 'review_note' => null,
            'installation_unit' => 1, 'installation_phase' => 'before',
        ]);
        $this->post(route('admin.evidences.approve', $firstPolePhoto))->assertSessionHas('success');
        $this->get($poleReview)->assertOk()->assertSee('Batalkan Approval')->assertSee('action="'.$resetPolePhoto.'"', false);
        $this->post($resetPolePhoto)->assertSessionHas('success');
        $this->post(route('admin.evidences.reject', $firstPolePhoto), ['review_note' => 'Foto terlalu gelap.'])
            ->assertSessionHas('success');
        $this->actingAs($mitra);
        $this->get($measurement)->assertForbidden();
        foreach ([1 => ['progress', 'after'], 2 => ['evidence'], 3 => ['before', 'progress', 'after']] as $unit => $phases) {
            foreach ($phases as $phase) {
                $this->post($upload, $installationUpload + [
                    'photos' => [$this->installationPhoto()],
                    'installation_unit' => $unit, 'installation_phase' => $phase,
                ], $jsonHeaders)->assertOk();
            }
        }
        $this->assertSame('pengukuran', $lop->fresh()->status_progress);
        $this->get($installation)->assertOk()->assertSee('href="'.$measurement.'"', false);
        $this->get($measurement)->assertOk();
        $this->get($finishing)->assertForbidden();
        foreach (['file_sor', 'opm', 'kedalaman', 'eviden_lainnya'] as $item) {
            $this->post(route('waspang.measurement-check.toggle', [$lop->project_id, $item]), ['is_not_applicable' => true])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame('pengukuran', $lop->fresh()->status_progress);
        $this->post($upload, $measureUpload + ['photos' => [UploadedFile::fake()->image('otdr.jpg')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('finishing', $lop->fresh()->status_progress);
        $this->get($measurement)->assertOk()->assertSee('href="'.$finishing.'"', false)->assertDontSee('exif-js');
        $this->get($finishing)->assertOk()->assertSee('Pengukuran<span class="sr-only">. Menunggu review</span>', false)
            ->assertDontSee('exif-js');
        (clone $workEvidence)->where('evidence_type', 'otdr')->update(['status' => 'rejected']);
        $this->get($measurement)->assertOk()->assertSee('href="'.$finishing.'"', false);
        $this->get($finishing)->assertOk()->assertSee('Pengukuran<span class="sr-only">. Eviden ditolak</span>', false);
        $this->get($mitraPreparation)->assertOk()->assertSee('aria-valuenow="0"', false);

        DB::table('designators')->where('designator', 'M-CABLE')->update(['progress_category' => 'ODP']);

        $this->actingAs($reviewer)->get(route('admin.evidences.review.instalasi', $lop->project_id))
            ->assertOk()->assertSee('6/9 terunggah')->assertSee('ODP 3')->assertSee('Before')->assertSee('After');
        $this->actingAs($mitra)->get($installation)
            ->assertOk()->assertSee('Unggah foto ODP 2 Before')->assertSee('Unggah foto ODP 2 Progress')->assertSee('Unggah foto ODP 2 After');
        $this->get($measurement)->assertForbidden();
        DB::table('designators')->where('designator', 'M-CABLE')->update(['progress_category' => 'TIANG']);
        $this->actingAs($reviewer);
        $labelingReview = route('admin.evidences.review.finishing', $lop->project_id);
        $this->get($labelingReview)->assertOk()->assertSee('Menunggu pilihan item pelabelan')->assertDontSee('Tidak Ada Item Pelabelan');
        $labelingDecision = route('waspang.projects.labeling.store', $lop->project_id);
        $itemId = $installationUpload['boq_item_id'];
        $labelingUpload = [
            'stage' => 'finishing', 'evidence_type' => 'final_boq', 'boq_item_id' => $itemId,
        ];
        $this->actingAs($otherMitra)->post($labelingDecision, ['decision' => 'not_required'])->assertForbidden();
        $this->actingAs($mitra)->get($finishing)->assertOk()->assertSee('Pilih Item Pelabelan')->assertSee('BOQ Plan');
        $this->post($upload, $labelingUpload + ['photos' => [UploadedFile::fake()->image('pelabelan.jpg')]], $jsonHeaders)
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->from($finishing)->post($labelingDecision, ['decision' => 'selected', 'boq_item_ids' => [999999]])
            ->assertSessionHasErrors('boq_item_ids');
        $this->post($labelingDecision, ['decision' => 'selected', 'boq_item_ids' => [$itemId]])->assertSessionHasNoErrors();
        $this->get($finishing)->assertOk()->assertSee('Upload Eviden Pelabelan')
            ->assertSee('id="uploadModal" role="dialog"', false)->assertSee('Pilih/Ambil Eviden Pelabelan')
            ->assertSee('Preview Foto')->assertSee('Volume BOQ Plan')
            ->assertSee('const finishingUploadForm', false);
        $this->post($upload, $labelingUpload + ['photos' => [UploadedFile::fake()->image('pelabelan.jpg')->size(10241)]], $jsonHeaders)
            ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        $this->post($upload, $labelingUpload + ['photos' => [UploadedFile::fake()->image('pelabelan.jpg')->size(10240)]], $jsonHeaders)
            ->assertOk();
        $labelingPhoto = (clone $workEvidence)->where('stage', 'finishing')->first();
        Storage::disk('public')->assertExists($labelingPhoto->file_path);
        $this->actingAs($reviewer)->get($labelingReview)->assertOk()->assertSee('M-CABLE')->assertSee('ID-'.$labelingPhoto->id_evidence);
        $this->post(route('admin.evidences.reject', $labelingPhoto->id_evidence), ['review_note' => 'Label belum terbaca.'])
            ->assertSessionHas('success');
        $this->actingAs($mitra)->get($finishing)->assertOk()->assertSee('Label belum terbaca.');
        $this->post(route('waspang.evidence.replace', $labelingPhoto->id_evidence), ['file' => UploadedFile::fake()->image('label-besar.jpg')->size(10241)])
            ->assertSessionHasErrors(['file' => 'Ukuran setiap berkas eviden maksimal 10 MB.']);
        $this->post(route('waspang.evidence.replace', $labelingPhoto->id_evidence), ['file' => UploadedFile::fake()->image('label-baru.jpg')->size(10240)])
            ->assertSessionHas('success');
        Storage::disk('public')->assertExists($labelingPhoto->file_path);
        $this->assertDatabaseHas('evidences', ['id_evidence' => $labelingPhoto->id_evidence, 'status' => 'pending', 'review_note' => null]);

        (clone $workEvidence)->whereIn('evidence_type', ['mos', 'progress_boq'])->where('id_evidence', '!=', $firstPolePhoto)->update(['status' => 'approved']);
        DB::table('lop_golive_submissions')->insert([
            'lop_id' => $id, 'submission_status' => 'draft',
            'abd_valid4_path' => 'abd.pdf', 'kml_path' => 'map.kml',
        ]);
        foreach (['abd.pdf', 'map.kml'] as $draftPath) {
            Storage::disk('public')->put($draftPath, 'draft');
        }
        (require database_path('migrations/2026_12_29_120000_add_admin_mitra_role.php'))->up();
        $mitra->update(['mitra_name' => 'Mitra ABC']);
        $adminMitra = $this->account('admin_mitra');
        $adminMitra->update(['mitra_name' => 'mitra abc']);
        $otherAdminMitra = $this->account('admin_mitra');
        $otherAdminMitra->update(['mitra_name' => 'Mitra XYZ']);
        $mitraDashboard = route('admin-mitra.dashboard');
        $inbox = route('admin-mitra.golive.index');
        $detail = route('admin-mitra.golive.show', $id);
        $uploadDocuments = route('admin-mitra.golive.upload', $id);
        $submitGolive = route('admin.evidences.golive.submit', $lop->project_id);
        $this->actingAs($adminMitra)->get(route('dashboard'))->assertRedirect($mitraDashboard);
        $this->get($mitraDashboard)->assertOk()->assertDontSee('LOP Kupang')
            ->assertViewHas('counts', ['ready' => 0, 'draft' => 0, 'waiting' => 0, 'golive' => 0]);
        $this->get($inbox)->assertOk()->assertDontSee('LOP Kupang');
        $this->get($detail)->assertNotFound();
        $this->post($uploadDocuments, ['mancore' => [UploadedFile::fake()->image('mancore.jpg')]])
            ->assertSessionHasErrors('documents');
        $this->actingAs($reviewer)->post($submitGolive)->assertForbidden();
        $this->get($mitraDashboard)->assertForbidden();
        $this->assertSame('finishing', $lop->fresh()->status_progress);
        $this->assertDatabaseHas('lop_golive_submissions', ['lop_id' => $id, 'submission_status' => 'draft']);
        (clone $workEvidence)->where('evidence_type', 'otdr')->update(['status' => 'approved']);
        $this->post($submitGolive)->assertForbidden();
        (clone $workEvidence)->where('id_evidence', $firstPolePhoto)->update(['status' => 'approved']);
        foreach (['instalasi' => 2, 'pengukuran' => 3, 'finishing' => 4] as $page => $number) {
            $url = route('waspang.projects.'.$page, $lop->project_id);
            $this->actingAs($otherMitra)->get($url)->assertForbidden();
            $this->actingAs($mitra)->get($url)->assertOk()
                ->assertSee('Step '.$number.' · '.ucfirst($page))
                ->assertSee('aria-label="Tahapan pekerjaan Mitra"', false);
        }
        $this->get($mitraPreparation)->assertOk()->assertSee('aria-valuenow="75"', false);
        $this->get(route('waspang.inbox'))->assertOk()->assertSee('aria-valuenow="75"', false);
        $this->get(route('waspang.ready-ut'))->assertOk()->assertDontSee('LOP Kupang');
        $this->actingAs($reviewer)->post($submitGolive)->assertForbidden();
        $this->actingAs($mitra)->post($labelingDecision, ['decision' => 'not_required'])->assertSessionHas('success');
        $this->get($finishing)->assertOk()->assertSee('Tidak Ada Item Pelabelan')->assertSee('Riwayat Eviden Finishing')
            ->assertDontSee('Upload Eviden Pelabelan')->assertDontSee('id="uploadModal"', false);
        $this->actingAs($reviewer)->get($labelingReview)->assertOk()->assertSee('Tidak Ada Item Pelabelan')
            ->assertSee('Riwayat Eviden Finishing')->assertDontSee('Menunggu pilihan item pelabelan');
        $this->actingAs($reviewer)->post($submitGolive)->assertForbidden();
        $this->get(route('admin.evidences.review.golive', $lop->project_id))->assertOk()
            ->assertSee('Mode lihat dokumen')
            ->assertSee('Admin Mitra perusahaan pelaksana')
            ->assertSee('abd.pdf')
            ->assertDontSee('id="golive-draft-form"', false)
            ->assertDontSee('type="file"', false)
            ->assertDontSee('golivePreviewFiles', false)
            ->assertDontSee('Save Draft');
        $this->post(route('admin.evidences.golive.draft', $lop->project_id), [
            'mancore' => [UploadedFile::fake()->image('reviewer.jpg')],
        ])->assertForbidden();
        $this->post(route('admin.evidences.golive.remove', $lop->project_id), [
            'key' => 'abd_valid4', 'path' => 'abd.pdf',
        ])->assertForbidden();
        $this->post($uploadDocuments)->assertForbidden();
        $this->actingAs($otherAdminMitra)->get($inbox)->assertOk()->assertDontSee('LOP Kupang');
        $this->get($mitraDashboard)->assertOk()->assertDontSee('LOP Kupang')
            ->assertViewHas('counts', ['ready' => 0, 'draft' => 0, 'waiting' => 0, 'golive' => 0]);
        $this->get($detail)->assertNotFound();
        $this->post($uploadDocuments, ['mancore' => [UploadedFile::fake()->image('wrong.jpg')]])->assertNotFound();
        $this->actingAs($adminMitra)->get($mitraDashboard)->assertOk()->assertSee($inbox)
            ->assertSee('LOP Kupang')->assertViewHas('counts', ['ready' => 0, 'draft' => 1, 'waiting' => 0, 'golive' => 0]);
        $this->get($inbox)->assertOk()->assertSee('Dashboard Admin Mitra')
            ->assertSee('Menu Admin Mitra')->assertSee('LOP Kupang')->assertSee('2/4')
            ->assertDontSee(route('sdi.golive.index'));
        $this->get(route('admin-mitra.golive.index', ['search' => 'Kupang', 'per_page' => 20]))
            ->assertOk()->assertSee('LOP Kupang');
        $this->get(route('admin-mitra.golive.index', ['search' => 'LOP Tidak Cocok']))
            ->assertOk()->assertDontSee('LOP Kupang')->assertSee('LOP tidak ditemukan dalam antrean.');
        $this->get($detail)->assertOk()->assertSee('Capture Valins')->assertSee('PDF ABD &amp; Valid4', false)
            ->assertSee('Simpan dokumen')->assertDontSee('Verifikasi & Golive-kan LOP');
        $this->post($uploadDocuments, ['capture_valins' => [UploadedFile::fake()->image('valins.jpg')]])
            ->assertRedirect($detail)->assertSessionHas('success');
        $this->get($inbox)->assertOk()->assertSee('3/4');
        $this->assertSame('finishing', $lop->fresh()->status_progress);
        $this->assertDatabaseMissing('telegram_webhook_events', ['lop_id' => $id, 'event_type' => 'sdi_verification_requested']);
        $this->post($uploadDocuments, ['mancore' => [UploadedFile::fake()->image('mancore.jpg')]])
            ->assertRedirect($detail)->assertSessionHas('success');
        $this->assertSame('fi_ogp_golive', $lop->fresh()->status_progress);
        $this->assertDatabaseHas('lop_golive_submissions', ['lop_id' => $id, 'submission_status' => 'submitted', 'submitted_by' => $adminMitra->getKey()]);
        $path = DB::table('lop_golive_submissions')->where('lop_id', $id)->value('mancore_path');
        Storage::disk('local')->assertExists($path);
        $this->get($inbox)->assertOk()->assertDontSee('LOP Kupang');
        $this->get($mitraDashboard)->assertOk()->assertSee('LOP Kupang')
            ->assertViewHas('counts', ['ready' => 0, 'draft' => 0, 'waiting' => 1, 'golive' => 0]);
        $this->post($uploadDocuments, ['mancore' => [UploadedFile::fake()->image('again.jpg')]])
            ->assertSessionHasErrors('documents');
        $this->assertSame(1, DB::table('telegram_webhook_events')->where('lop_id', $id)
            ->where('event_type', 'sdi_verification_requested')->count());
        $fileView = route('admin.evidences.golive.file', [$lop->project_id, 'mancore', 0]);
        $preview = $this->actingAs($reviewer)->get($fileView)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));
        $this->actingAs($outside)->get($fileView)->assertForbidden();
        $this->actingAs($otherAdminMitra)->get(route('admin-mitra.golive.download', [$id, 'mancore', 0]))->assertNotFound();
        DB::table('roles')->insert(['code' => 'sdi', 'name' => 'SDI']);
        $this->actingAs($this->account('sdi'))->get(route('sdi.golive.file', [$id, 'mancore', 0]))->assertOk()->assertDownload();
        $this->get(route('sdi.golive.index'))->assertOk()->assertSee('LOP Kupang');
        $this->actingAs($mitra)->post($labelingDecision, ['decision' => 'selected', 'boq_item_ids' => [$itemId]])->assertForbidden();
        $this->actingAs($mitra)->get(route('waspang.inbox', ['filter' => 'complete']))->assertOk()
            ->assertSee('LOP Kupang')->assertSee('aria-valuenow="100"', false)->assertDontSee('Permintaan Uji Terima');
        $this->get(route('waspang.ready-ut'))->assertOk()->assertSee('LOP Kupang')->assertSee('aria-valuenow="100"', false);
        $this->get(route('waspang.dashboard'))->assertOk()
            ->assertSee('1 dari 1 LOP Selesai')->assertSee('aria-valuenow="100"', false);
        $lop->update(['status_progress' => 'golive', 'is_golive' => true]);
        $this->get(route('waspang.inbox', ['filter' => 'complete']))->assertOk()->assertSee('Permintaan Uji Terima');
        $this->get(route('waspang.ready-ut'))->assertOk()->assertSee('Permintaan Uji Terima');
        $this->actingAs($adminMitra)->get($mitraDashboard)->assertOk()->assertSee('LOP Kupang')
            ->assertViewHas('counts', ['ready' => 0, 'draft' => 0, 'waiting' => 0, 'golive' => 1]);
    }

    public function test_waspang_tif_can_change_or_release_mitra_without_resetting_pt3_work(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $outside = $this->account('waspang_tif', 'MATARAM');
        $firstMitra = $this->account('waspang');
        $nextMitra = $this->account('waspang');
        $preparation = $this->importIhld($admin, "PT3-ASSIGN,LOP Pindah Mitra,KUPANG\n");
        $lop = $preparation->lop;
        $id = $lop->getKey();
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $assign = route('pt3.preparation.assign', $id);
        $reassign = route('pt3.preparation.reassign', $id);
        $reset = route('pt3.preparation.reset-assign', $id);
        $changeForm = route('pt3.preparation.action-form', [$id, 'reassign']);
        $assignForm = route('pt3.preparation.action-form', [$id, 'assign']);
        $upload = route('waspang.evidence.upload', $lop->project_id);

        $this->actingAs($reviewer)->post($assign, ['mitra_id' => $firstMitra->getKey()])->assertSessionHasNoErrors();
        $this->actingAs($firstMitra)->post($upload, [
            'stage' => 'material_delivery', 'evidence_type' => 'material_delivery',
            'photos' => [UploadedFile::fake()->image('foto.jpg')],
        ])->assertSessionHasNoErrors();
        $started = $preparation->fresh();
        $this->assertSame('material_delivery', $lop->fresh()->status_progress);

        $pt2Project = DB::table('pt2_projects')->insertGetId(['project_name' => 'PT2 aktif']);
        $finishedProject = DB::table('pt2_projects')->insertGetId(['project_name' => 'PT2 GoLive']);
        foreach ([$pt2Project, $pt2Project, $finishedProject] as $projectId) {
            $pt2Lop = DB::table('pt2_lops')->insertGetId([
                'pt2_project_id' => $projectId, 'status_progress' => 'instalasi', 'is_golive' => $projectId === $finishedProject,
            ]);
            DB::table('pt2_assignments')->insert([
                'pt2_project_id' => $projectId, 'pt2_lop_id' => $pt2Lop, 'teknisi_id' => $nextMitra->getKey(),
            ]);
        }
        $change = ['current_mitra_id' => $firstMitra->getKey(), 'mitra_id' => $nextMitra->getKey()];
        $this->actingAs($outside)->get($changeForm)->assertNotFound();
        $this->patch($reassign, $change)->assertNotFound();
        $this->delete($reset, ['current_mitra_id' => $firstMitra->getKey()])->assertNotFound();
        $this->actingAs($admin)->patch($reassign, $change)->assertForbidden();

        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()
            ->assertSee('Reassign Mitra')->assertDontSee('Reset Assign');
        $this->get($changeForm)->assertOk()->assertSee('Mitra saat ini')->assertSee('1 proyek aktif')
            ->assertSee('Reset Assign')->assertSee('name="_method" value="DELETE"', false)
            ->assertViewHas('mitraOptions', fn ($options) => $options->find($nextMitra->getKey())->active_projects_count === 1
                && ! $options->find($firstMitra->getKey()));
        $this->patch($reassign, $change)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pt3_preparations', ['lop_id' => $id, 'mitra_id' => $nextMitra->getKey(), 'review_status' => 'assigned']);
        $this->assertDatabaseHas('pro_assign', ['project_id' => $lop->project_id, 'waspang_id' => $nextMitra->getKey()]);
        $this->assertDatabaseHas('project_activity_logs', ['lop_id' => $id, 'activity_type' => 'pt3_mitra_reassigned']);
        $this->assertDatabaseHas('telegram_webhook_events', ['lop_id' => $id, 'recipient_user_id' => $nextMitra->getKey(), 'event_type' => 'project_assigned']);
        $this->delete($reset, ['current_mitra_id' => $firstMitra->getKey()])->assertSessionHasErrors('mitra_id');
        $this->actingAs($firstMitra)->post($upload)->assertForbidden();

        DB::table('pro_assign')->where('project_id', $lop->project_id)->update(['teknisi_id' => 999]);
        $this->actingAs($reviewer)->delete($reset, ['current_mitra_id' => $nextMitra->getKey()])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pt3_preparations', ['lop_id' => $id, 'mitra_id' => null, 'review_status' => 'verified']);
        $this->assertDatabaseHas('pro_assign', ['project_id' => $lop->project_id, 'waspang_id' => null, 'teknisi_id' => 999]);
        $this->assertDatabaseHas('project_activity_logs', ['lop_id' => $id, 'activity_type' => 'pt3_mitra_assignment_reset']);
        $this->assertEquals($started->reviewed_at, $preparation->fresh()->reviewed_at);
        $this->assertSame('material_delivery', $lop->fresh()->status_progress);
        $this->assertDatabaseHas('evidences', ['lop_id' => $id, 'uploaded_by' => $firstMitra->getKey(), 'status' => 'pending']);
        $this->get($assignForm)->assertOk()->assertDontSee('Reset Assign')->assertViewHas('mitraOptions',
            fn ($options) => $options->find($nextMitra->getKey())->active_projects_count === 1);
        $this->actingAs($nextMitra)->post($upload)->assertForbidden();
        $this->actingAs($reviewer)->post($assign, ['mitra_id' => $firstMitra->getKey()])->assertSessionHasNoErrors();
        $this->assertSame('material_delivery', $lop->fresh()->status_progress);

        DB::table('lops')->where('id_lop', $id)->update(['is_golive' => true, 'status_progress' => 'golive']);
        $this->get($changeForm)->assertStatus(409);
        $this->delete($reset, ['current_mitra_id' => $firstMitra->getKey()])->assertSessionHasErrors('mitra_id');
    }

    private function installationPhoto(): UploadedFile
    {
        $file = UploadedFile::fake()->image('camera.jpg');
        $jpg = file_get_contents($file->getPathname());
        $exif = "Exif\0\0II".pack('vVv', 42, 8, 1).pack('vvVVV', 0x010F, 2, 8, 26, 0)."Camera\0\0";

        return UploadedFile::fake()->createWithContent('camera.jpg', substr($jpg, 0, 2)
            ."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpg, 2));
    }

    private function uploadBoq(User $admin, string $ihld, int $quantity): void
    {
        $path = 'imports/'.uniqid().'.xlsx';
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['DESIGNATOR', $ihld], ['M-CABLE', $quantity]], null, 'A1', true);
        (new Xlsx($spreadsheet))->save(Storage::disk('local')->path($path));
        $spreadsheet->disconnectWorksheets();

        $import = ImportProcess::create([
            'uuid' => uniqid(), 'import_type' => 'boq', 'project_type' => 'internal', 'customer_id' => 1,
            'original_file_name' => basename($path), 'stored_file_path' => $path, 'disk' => 'local', 'status' => 'queued',
            'uploaded_by' => $admin->getKey(), 'summary' => ['options' => ['package_id' => 1, 'mapping_by' => 'id_ihld']],
        ]);
        app(\App\Services\Imports\BoqImportService::class)->process($import);
        $this->assertSame('completed', $import->fresh()->status);
    }

    public function test_ihld_import_deduplicates_rows_and_reimport_preserves_identity(): void
    {
        $admin = $this->account('admin_tif');
        $first = $this->importIhld($admin, "IHLD-1,LOP Asli,KUPANG\nihld-1,Duplikat,MATARAM\n");
        $firstImport = ImportProcess::query()->latest('id_import')->firstOrFail();
        $this->assertSame(1, (int) $firstImport->created_count);
        $this->assertSame(1, $firstImport->summary['project_created']);
        $this->assertSame(1, $firstImport->summary['lop_created']);
        $firstImport->update(['created_count' => 2]);
        $this->actingAs($admin)->getJson(route('admin.import.pid.status', $firstImport->uuid))
            ->assertOk()->assertJsonPath('data.created_count', 1);
        $this->importIhld($admin, "ihld-1,Nama Baru,MATARAM\n");

        $this->assertDatabaseCount('lops', 1);
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('pt3_preparations', 1);
        $this->assertDatabaseHas('lop_stage_histories', ['lop_id' => $first->lop->getKey(), 'stage_code' => 'inisiasi']);
        $this->assertDatabaseHas('import_processes_errors', ['error_code' => 'duplicate_data']);
        $this->assertSame('LOP Asli', $first->lop->fresh()->lop_name);
        $this->assertSame('KUPANG', $first->fresh()->district);
    }

    public function test_deployment_summary_loads_staging_positions_only_on_request(): void
    {
        DB::statement('ALTER TABLE lops ADD COLUMN pid_sap TEXT');
        DB::connection()->getPdo()->sqliteCreateFunction('regexp', fn ($pattern, $value) => preg_match('/'.$pattern.'/', $value), 2);

        $actor = $this->account('superadmin');
        $lop = $this->importIhld($actor, "REPORT-MOVED,LOP Bergerak,KUPANG\nREPORT-IDLE,LOP Diam,KUPANG\n")->lop;
        DB::table('project_activity_logs')->insert([
            'project_id' => $lop->project_id,
            'lop_id' => $lop->getKey(),
            'user_id' => $actor->getKey(),
            'activity_type' => 'upload_evidence',
            'title' => 'Unggah bukti',
            'stage' => 'instalasi',
            'created_at' => now(),
        ]);
        $path = '/admin/report-deployment?tab=summary&date='.now()->toDateString();

        $this->actingAs($actor)->get($path)->assertOk()
            ->assertSee('LOP Bergerak')->assertDontSee('LOP Diam')
            ->assertViewHas('summaryData', fn (array $data) => $data['branches'][0]['total_lops'] === 2
                && ! array_key_exists('all_lops', $data['branches'][0]));
        $this->getJson($path.'&data=positions')->assertOk()
            ->assertJsonCount(2, 'positions.KUPANG')
            ->assertJsonPath('positions.KUPANG.0.movement_status', 'active')
            ->assertJsonPath('positions.KUPANG.0.activities.0.actor', $actor->name)
            ->assertJsonPath('positions.KUPANG.1.movement_status', 'inactive');
    }

    public function test_ihld_archive_keeps_the_active_lop_and_blocks_duplicate_ids_across_categories(): void
    {
        $admin = $this->account('superadmin');
        $active = $this->importIhld($admin, "IHLD-ACTIVE,LOP Aktif,KUPANG\n")->lop;
        $orphan = DB::table('lops')->insertGetId([
            'project_id' => 9999, 'id_ihld' => ' ihld-active ', 'lop_name' => 'LOP Aktif',
            'branch' => 'KUPANG', 'status_progress' => 'inisiasi',
        ]);
        DB::table('lop_stage_histories')->insert(['lop_id' => $orphan, 'stage_code' => 'inisiasi']);

        $migration = require database_path('migrations/2026_12_13_124000_enforce_unique_active_ihld.php');
        $migration->up();
        $this->assertDatabaseCount('lops', 1);
        $this->assertDatabaseHas('lops', ['id_lop' => $active->getKey(), 'normalized_ihld' => 'IHLD-ACTIVE']);
        $archive = DB::table('archived_duplicate_ihld_lops')->where('lop_id', $orphan)->first();
        $payload = json_decode($archive->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('inisiasi', $payload['children']['lop_stage_histories'][0]['stage_code']);

        $values = ['Open', 'PT2-AERIAL', 'LOP Ganda', 'ihld-active', 'TIF', 'JPP', '1',
            'REGIONAL III', 'WITEL', 'WITEL LAMA', 'KPN', 1000, 8, 'AREA 3', 'BALNUS', 'KUPANG'];
        $pt2 = $this->importWorkbook($admin, 'pt2_untsel', [$values]);
        $this->assertDatabaseCount('pt2_lops', 0);
        $this->assertDatabaseHas('import_processes_errors', [
            'import_process_id' => $pt2->getKey(), 'error_code' => 'ihld_category_conflict',
        ]);
        $migration->down();
        $this->assertDatabaseHas('lops', ['id_lop' => $orphan]);
        $this->assertDatabaseHas('lop_stage_histories', ['lop_id' => $orphan, 'stage_code' => 'inisiasi']);
    }

    public function test_waspang_tif_can_view_the_admin_kml_only_in_its_district(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $outside = $this->account('waspang_tif', 'MATARAM');
        $lop = $this->importIhld($admin, "KML-01,LOP Peta Kupang,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);

        $viewKml = route('pt3.preparation.view-kml', $lop);
        $fileKml = route('pt3.preparation.view-kml', ['lop' => $lop->getKey(), 'file' => 1]);
        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()->assertDontSee('View KML');
        $this->get($viewKml)->assertNotFound();

        $kml = '<kml xmlns="http://www.opengis.net/kml/2.2"><Placemark><name>Patok</name><Point><coordinates>123.61,-10.17,0</coordinates></Point></Placemark></kml>';
        $this->actingAs($admin)->post(route('pt3.preparation.kml', $lop), [
            'kml_file' => UploadedFile::fake()->createWithContent('desain.kml', $kml),
        ])->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($lop->project->fresh()->kml_file);
        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()->assertSee('View KML')->assertSee($viewKml);
        $this->get($viewKml)->assertOk()->assertViewIs('admin.projects.kml-map')
            ->assertViewHas('kmlUrl', $fileKml)->assertSee('LOP Peta Kupang');
        $file = $this->get($fileKml)->assertOk()->assertHeader('Content-Type', 'application/vnd.google-earth.kml+xml');
        $this->assertSame($kml, $file->streamedContent());
        $this->actingAs($outside)->get($viewKml)->assertNotFound();
        $this->get($fileKml)->assertNotFound();
        $this->actingAs($this->account('waspang'))->get($fileKml)->assertForbidden();
    }

    public function test_admin_tif_can_replace_and_remove_the_active_kml_without_losing_history(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $lop = $this->importIhld($admin, "KML-MANAGE,LOP Desain,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $project = $lop->project;
        $index = route('program.pt3');
        $form = route('pt3.preparation.kml-form', $lop);
        $upload = route('pt3.preparation.kml', $lop);
        $remove = route('pt3.preparation.kml.destroy', $lop);
        $file = route('pt3.preparation.view-kml', ['lop' => $lop->getKey(), 'file' => 1]);
        $design = '<k:kml xmlns:k="http://www.opengis.net/kml/2.2"><k:Placemark><k:Point><k:coordinates>123.61,-10.17,0</k:coordinates></k:Point></k:Placemark></k:kml>';
        $replacement = '<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Versi baru</name></Document></kml>';

        $this->actingAs($admin)->get($form)->assertOk()->assertSee('Unggah KML')->assertDontSee('Hapus KML');
        $this->from($index)->post($upload, ['kml_file' => UploadedFile::fake()->createWithContent('lama.kml', $design)])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $original = $project->refresh()->kml_file;
        $this->assertEquals(-10.17, $project->kml_lat);
        $this->assertEquals(123.61, $project->kml_lng);
        $this->get($index)->assertSee('Kelola KML');
        $this->get($form)->assertSee('lama.kml')->assertSee('Ganti KML')->assertSee('Hapus KML');
        $this->post($upload, ['kml_file' => UploadedFile::fake()->createWithContent('salah.xml', '<order>invalid</order>')])
            ->assertSessionHasErrors('kml_file');
        $this->assertSame($original, $project->refresh()->kml_file);

        $this->from($index)->post($upload, ['kml_file' => UploadedFile::fake()->createWithContent('baru.kml', $replacement)])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $active = $project->refresh()->kml_file;
        $this->assertNotSame($original, $active);
        $this->assertNull($project->kml_lat);
        $this->assertNull($project->kml_lng);
        $this->delete($remove, ['kml_version' => hash('sha256', $original)])->assertSessionHasErrors('kml_version');
        $this->assertSame($active, $project->refresh()->kml_file);
        $this->assertSame($replacement, $this->actingAs($reviewer)->get($file)->assertOk()->streamedContent());
        $this->delete($remove, ['kml_version' => hash('sha256', $active)])->assertForbidden();

        $version = ['kml_version' => hash('sha256', $active)];
        $this->actingAs($admin)->from($index)->delete($remove, $version)->assertRedirect($index)->assertSessionHasNoErrors();
        $this->delete($remove, $version)->assertRedirect($index)->assertSessionHasNoErrors();
        $this->assertNull($project->refresh()->kml_file);
        Storage::disk('public')->assertExists([$original, $active]);
        $archives = \App\Models\ProjectActivityLog::where('lop_id', $lop->getKey())
            ->where('activity_type', 'survey_admin_kml_archived')->oldest('id_project_activity')->pluck('meta');
        $this->assertSame([
            ['kml_path' => $original, 'reason' => 'replaced'],
            ['kml_path' => $active, 'reason' => 'removed'],
        ], $archives->all());
        $this->get($form)->assertSee('Unggah KML')->assertDontSee('Hapus KML');
        $this->actingAs($reviewer)->get($file)->assertNotFound();
    }

    public function test_superadmin_opens_the_shared_kml_modal_from_the_pt3_project_actions(): void
    {
        $superadmin = $this->account('superadmin');
        $lop = $this->importIhld($superadmin, "KML-SUPER,LOP Kelola Peta,KUPANG\n")->lop;
        $this->uploadBoq($superadmin, $lop->id_ihld, 10);
        $index = route('program.pt3');
        $form = route('pt3.preparation.kml-form', $lop);
        $upload = route('pt3.preparation.kml', $lop);
        $remove = route('pt3.preparation.kml.destroy', $lop);

        $this->actingAs($superadmin)->get($index)->assertOk()
            ->assertSee('Upload KML')->assertSee(\Illuminate\Support\Js::from($form)->toHtml(), false)
            ->assertSee('x-ref="dialog"', false);
        $kml = '<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Peta</name></Document></kml>';
        $this->from($index)->post($upload, ['kml_file' => UploadedFile::fake()->createWithContent('desain.kml', $kml)])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $active = $lop->project->fresh()->kml_file;
        $this->get($index)->assertOk()->assertSee('Kelola KML');
        $this->get($form)->assertOk()->assertViewIs('admin.preparation.kml-form')
            ->assertSee('desain.kml')->assertSee('Ganti KML')->assertSee('Hapus KML')->assertSee($remove);
        $this->delete($remove, ['kml_version' => hash('sha256', $active)])->assertRedirect($index)->assertSessionHasNoErrors();
        $this->assertNull($lop->project->fresh()->kml_file);
        Storage::disk('public')->assertExists($active);
    }

    public function test_workbook_metadata_and_regional_inbox_for_all_three_categories(): void
    {
        $admin = $this->account('superadmin');
        $reviewer = $this->account('waspang_tif', 'SURAKARTA');
        $reviewer->update(['area_id' => 3, 'region' => 'JATENG DIY']);
        $wrongArea = $this->account('waspang_tif', 'SURAKARTA');
        $wrongArea->update(['area_id' => 2, 'region' => 'JATENG DIY']);
        $wrongRegion = $this->account('waspang_tif', 'SURAKARTA');
        $wrongRegion->update(['area_id' => 3, 'region' => 'JATIM']);
        (require database_path('migrations/2026_12_10_140000_create_area_region_branch_masters.php'))->up();
        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->up();
        $reviewer->refresh();
        $wrongArea->refresh();
        $wrongRegion->refresh()->update(['branch_id' => $reviewer->branch_id]);
        $mitra = $this->account('waspang');
        $mitra->update(['mitra_name' => 'PT Jaringan Solo']);
        $otherMitra = $this->account('waspang');

        $row = [
            'Go Deploy', 'PT3-AERIAL', 'Proyek dari Template PT3', '00120', 'TIF', 'JPP Existing', 'Batch 1',
            'REGIONAL III', 'SOLO JATENG TIMUR', 'SOLO', 'SLO', '15250.75', 16,
            'AREA 3', 'JATENG-DIY', 'SURAKARTA', 'golive', 'ignored-pid',
        ];
        $badLocation = array_replace($row, [2 => 'Lokasi Salah', 3 => 'BAD-LOC', 14 => 'JATIM']);
        $badCategory = array_replace($row, [1 => 'PT2-AERIAL', 2 => 'Kategori Salah', 3 => 'BAD-CATEGORY']);
        $import = $this->importWorkbook($admin, 'internal', [$row, $badLocation, $badCategory]);
        $this->assertSame(1, $import->valid_rows);
        $this->assertSame(2, $import->invalid_rows);
        $lop = Lop::with('ihldMetadata.location')->where('id_ihld', '00120')->firstOrFail();
        $metadata = $lop->ihldMetadata;
        $this->assertSame('inisiasi', $lop->status_progress);
        $this->assertNull($lop->pid_sap);
        $this->assertSame('Batch 1', $lop->batch);
        $this->assertSame('Go Deploy', $metadata->status_order);
        $this->assertSame('TIF', $metadata->nama_cfu);
        $this->assertSame('SOLO', $metadata->witel_lama);
        $this->assertSame('15250.75', $metadata->capex_per_port);
        $this->assertSame(16, $metadata->port_plan);
        $this->assertSame('JATENG DIY', $metadata->location->region);
        $this->assertSame('SURAKARTA', $lop->branch);

        foreach (['pt2' => 'PT2-110', 'pt2_untsel' => 'PT2-120'] as $category => $id) {
            $pt2Row = array_replace($row, [1 => 'PT2-AERIAL', 2 => "Proyek {$id}", 3 => $id, 11 => '-', 12 => 0]);
            $this->importWorkbook($admin, $category, [$pt2Row]);
        }
        $pt2 = Pt2Lop::where('id_ihld', 'PT2-110')->firstOrFail();
        $untsel = Pt2Lop::where('id_ihld', 'PT2-120')->firstOrFail();
        $outsideProject = DB::table('pt2_projects')->insertGetId(['project_name' => 'PT2 luar branch', 'branch' => 'MATARAM']);
        DB::table('pt2_lops')->insert(['pt2_project_id' => $outsideProject, 'lop_name' => 'LOP luar branch', 'branch' => 'MATARAM']);
        $this->assertSame(0, $untsel->ihldMetadata->port_plan);
        $this->assertNull($untsel->ihldMetadata->capex_per_port);

        $this->actingAs($admin)->get(route('admin.data-ihld', [
            'category' => 'pt3', 'search' => '00120', 'region' => 'JATENG DIY', 'review_status' => 'draft',
        ]))->assertOk()->assertSee('Proyek dari Template PT3')
            ->assertViewHas('stats', ['total' => 1, 'boq_ready' => 0, 'active_count' => 1, 'drop_count' => 0]);
        $this->get(route('admin.data-ihld', ['category' => 'pt2']))->assertOk()
            ->assertSee('PT2-110')->assertDontSee('PT2-120');
        $this->get(route('admin.data-ihld', ['category' => 'pt2_untsel']))->assertOk()
            ->assertSee('PT2-120')->assertDontSee('PT2-110');
        $this->get(route('admin.data-ihld.show', ['pt2_untsel', $pt2->getKey()]))->assertNotFound();
        $this->get(route('admin.data-ihld.show', ['pt2_untsel', $untsel->getKey()]))->assertOk()->assertSee('Capex per Port');
        $this->get(route('admin.data-ihld.show', ['pt3', $lop->getKey()]))->assertOk()->assertSee('Buka Preparation');
        $this->get(route('admin.data-pid', ['type' => 'pt2']))->assertRedirect(route('admin.data-ihld', ['category' => 'pt2']));
        $export = $this->get(route('admin.data-ihld.export', ['category' => 'pt3', 'search' => '00120']))
            ->assertDownload('data-id-ihld-pt3.xlsx')->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($export)->getActiveSheet();
            $this->assertSame('00120', (string) $sheet->getCell('A2')->getValue());
            $this->assertSame('Data ID IHLD', $sheet->getTitle());
            $this->assertSame(2, $sheet->getHighestDataRow());
        } finally {
            unlink($export);
        }
        $this->actingAs($this->account('admin_tif'))->get(route('admin.data-ihld', ['category' => 'pt2_untsel']))
            ->assertOk()->assertSee('PT2-120')->assertDontSee('Download Excel');
        $this->get(route('admin.data-ihld.export'))->assertForbidden();
        $this->actingAs($reviewer)->get(route('admin.data-ihld'))->assertForbidden();

        $inbox = route('pt3.preparation.index');
        $untselInbox = route('pt3.preparation.index', ['category' => 'pt2_untsel']);
        $untselAssignModal = route('waspang-tif.pt2.assign-form', $untsel);
        foreach ([$wrongArea, $wrongRegion] as $outside) {
            $this->actingAs($outside)->get($inbox)->assertOk()->assertDontSee('Proyek dari Template PT3');
            $this->get($untselInbox)->assertOk()->assertDontSee('PT2-120');
            $this->post(route('pt3.preparation.assign', $lop), ['mitra_id' => $mitra->getKey()])->assertNotFound();
            $this->post(route('waspang-tif.pt2.assign', $untsel), ['mitra_id' => $mitra->getKey()])->assertNotFound();
            $this->get($untselAssignModal)->assertNotFound();
        }
        $this->actingAs($reviewer)->get($inbox)->assertOk()->assertDontSee('Proyek dari Template PT3');
        $this->assertSame('inisiasi', $lop->fresh()->status_progress);
        $this->assertDatabaseCount('pro_assign', 0);

        Pt3Preparation::where('lop_id', $lop->getKey())->update(['review_status' => 'pending']);
        $this->get($inbox)->assertOk()->assertSee('Proyek dari Template PT3')->assertSee('Area 3');
        $this->get(route('dashboard'))->assertViewHas('categoryTotals', ['PT 3' => 1, 'PT 2' => 1, 'PT 2 UNTSEL' => 1]);
        $this->getJson(route('dashboard', ['category' => 'PT 2']))->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('rows.0.pid', 'PT2-110');
        $this->getJson(route('dashboard', ['branch' => 'KUPANG']))->assertOk()->assertJsonPath('count', 0);

        $this->get(route('pt3.preparation.index', ['category' => 'pt2']))->assertOk()->assertSee('PT2-110')->assertDontSee('PT2-120');
        $this->get($untselInbox)->assertOk()->assertSee('PT2-120')->assertDontSee('PT2-110')
            ->assertSee('Inbox Waspang TIF')->assertSee('Approval Eviden')
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Bulk Import Data');
        $this->get(route('waspang-tif.pt2.assign-form', $pt2))->assertOk()->assertSee('PT Jaringan Solo');
        $this->get($untselAssignModal)->assertOk()->assertSee('Proyek PT2-120')->assertSee('Cari Mitra')->assertSee('PT Jaringan Solo');
        $this->from($untselInbox)->post(route('waspang-tif.pt2.assign', $untsel), ['mitra_id' => $mitra->getKey()])
            ->assertRedirect($untselInbox)->assertSessionHasNoErrors();
        $this->assertSame('survey', $untsel->fresh()->status_progress);
        $this->assertSame('inisiasi', $pt2->fresh()->status_progress);
        $this->get($untselInbox)->assertOk()->assertSee('PT Jaringan Solo');
        $this->assertDatabaseHas('pt2_assignments', [
            'pt2_lop_id' => $untsel->getKey(), 'teknisi_id' => $mitra->getKey(), 'assigned_by' => $reviewer->getKey(),
        ]);
        $this->actingAs($otherMitra)->get(route('teknisi.pt2.step5', $untsel))->assertForbidden();
        $this->actingAs($mitra)->get(route('teknisi.pt2.inbox'))->assertOk()->assertSee('Proyek PT2-120')->assertDontSee('Proyek PT2-110');
        $this->get(route('teknisi.pt2.step5', $untsel))->assertOk();

        DB::table('pt2_lops')->where('id_pt2_lop', $untsel->getKey())->update(['status_progress' => 'instalasi']);
        $this->actingAs($reviewer)->get($untselInbox)->assertOk()->assertSee('Reassign Mitra')->assertDontSee('Reset Assign');
        $this->get(route('waspang-tif.pt2.assign-form', ['lop' => $untsel, 'action' => 'reassign']))
            ->assertOk()->assertSee('Mitra saat ini')->assertSee('Reset Assign')->assertSee('name="_method" value="DELETE"', false)
            ->assertViewHas('mitraOptions', fn ($options) => ! $options->find($mitra->getKey()));
        $resetUntsel = route('waspang-tif.pt2.reset-assign', $untsel);
        $reassignUntsel = route('waspang-tif.pt2.reassign', $untsel);
        $payload = ['current_mitra_id' => $mitra->getKey(), 'mitra_id' => $otherMitra->getKey()];
        $this->actingAs($wrongArea)->patch($reassignUntsel, $payload)->assertNotFound();
        $this->delete($resetUntsel, ['current_mitra_id' => $mitra->getKey()])->assertNotFound();
        $this->actingAs($reviewer)->patch($reassignUntsel, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pt2_assignments', ['pt2_lop_id' => $untsel->getKey(), 'teknisi_id' => $otherMitra->getKey()]);
        $this->assertDatabaseHas('project_activity_logs', ['lop_id' => $untsel->getKey(), 'activity_type' => 'reassign_waspang_pt2']);
        $this->assertSame('instalasi', $untsel->fresh()->status_progress);
        $this->actingAs($mitra)->get(route('teknisi.pt2.step5', $untsel))->assertForbidden();
        $this->actingAs($otherMitra)->get(route('teknisi.pt2.step5', $untsel))->assertOk();

        $this->actingAs($reviewer);
        $this->delete($resetUntsel, ['current_mitra_id' => $mitra->getKey()])->assertSessionHasErrors('mitra_id');
        $this->delete($resetUntsel, ['current_mitra_id' => $otherMitra->getKey()])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('pt2_assignments', ['pt2_lop_id' => $untsel->getKey()]);
        $this->assertDatabaseHas('project_activity_logs', ['lop_id' => $untsel->getKey(), 'activity_type' => 'remove_waspang_assignment_pt2']);
        $this->get($untselAssignModal)->assertOk()->assertSee('Assign Mitra')->assertDontSee('Reset Assign');
        $this->post(route('waspang-tif.pt2.assign', $untsel), ['mitra_id' => $otherMitra->getKey()])->assertSessionHasNoErrors();
        $this->assertSame('instalasi', $untsel->fresh()->status_progress);
    }

    public function test_admin_tif_can_open_each_project_category_and_dashboard_drill_down(): void
    {
        $admin = $this->account('admin_tif');
        $waspangTif = $this->account('waspang_tif', 'KUPANG');
        $managed = $this->importIhld($admin, "DASH-01,LOP Waiting Verification,KUPANG\n");
        $managed->update(['review_status' => 'pending']);
        DB::table('lops')->where('id_lop', $managed->lop_id)->update(['status_progress' => 'go_deploy']);

        $legacy = DB::table('projects')->insertGetId(['project_name' => 'Legacy HEM', 'program' => 'HEM']);
        $legacyLop = DB::table('lops')->insertGetId([
            'project_id' => $legacy, 'lop_name' => 'LOP Legacy HEM', 'branch' => 'KUPANG', 'status_progress' => 'instalasi',
        ]);
        $siblingLop = DB::table('lops')->insertGetId([
            'project_id' => $legacy, 'lop_name' => 'LOP Legacy Sibling', 'branch' => 'KUPANG', 'status_progress' => 'finishing',
        ]);
        DB::table('boq_items')->insert([
            ['project_id' => $legacy, 'lop_id' => $legacyLop, 'designator' => 'BOQ-DASH-01', 'quantity_plan' => 10],
            ['project_id' => $legacy, 'lop_id' => $siblingLop, 'designator' => 'BOQ-SIBLING', 'quantity_plan' => 20],
        ]);
        $regular = DB::table('pt2_projects')->insertGetId(['project_name' => 'Regular PT2', 'branch' => 'KUPANG']);
        $untsel = DB::table('pt2_projects')->insertGetId([
            'program' => 'PT 2 UNTSEL', 'project_name' => 'UNTSEL Test Project', 'branch' => 'KUPANG',
        ]);
        $regularLop = DB::table('pt2_lops')->insertGetId([
            'pt2_project_id' => $regular, 'lop_name' => 'LOP from Regular PT2', 'status_progress' => 'instalasi',
        ]);
        $untselLop = DB::table('pt2_lops')->insertGetId([
            'pt2_project_id' => $untsel, 'lop_name' => 'LOP from UNTSEL', 'status_progress' => 'fi_ogp_golive',
            'sdi_approval_status' => 'pending',
        ]);
        DB::table('pt2_assignments')->insert(['pt2_lop_id' => $untselLop, 'teknisi_id' => $waspangTif->getKey()]);
        DB::table('pt2_boq_items')->insert(['pt2_lop_id' => $untselLop, 'designator' => 'BOQ-UNTSEL-MODAL', 'quantity_plan' => 5]);

        $this->actingAs($admin)->get(route('program.pt3'))->assertOk()
            ->assertSee('LOP Legacy HEM')->assertSee('Upload KML')->assertSee('LOP Waiting Verification')
            ->assertSee('popovertarget="pt3-actions-'.$managed->lop_id.'"', false)
            ->assertSee('x-ref="dialog"', false)
            ->assertSee(route('program.pt2'))->assertSee(route('program.pt2-untsel'))
            ->assertSee('Bulk Import Data')->assertSee('Master Data')
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Inbox Waspang TIF');
        $this->get(route('pt3.preparation.show', ['lop' => $managed->lop_id, 'modal' => 1]))->assertOk()
            ->assertSee('Berkas Pendukung')->assertSee('LOP Waiting Verification')->assertDontSee('<html', false);
        $this->get(route('pt3.preparation.kml-form', $managed->lop_id))->assertOk()
            ->assertSee(route('pt3.preparation.kml', $managed->lop_id))->assertSee('name="kml_file"', false);
        $this->get(route('program.pt3', ['lop_id' => $legacyLop, 'modal' => 1]))->assertOk()
            ->assertSee('BOQ-DASH-01')->assertDontSee('BOQ-SIBLING')->assertDontSee('LOP Legacy Sibling')->assertDontSee('<html', false);
        $this->get(route('program.pt2'))->assertOk()->assertSee('LOP from Regular PT2')
            ->assertDontSee('LOP from UNTSEL')->assertDontSee(route('pt2.timeline', $regularLop));
        $this->get(route('program.pt2-untsel'))->assertOk()->assertSee('LOP from UNTSEL')->assertDontSee('LOP from Regular PT2')
            ->assertSee('popovertarget="pt2-actions-'.$untselLop.'"', false)->assertDontSee('BOQ-UNTSEL-MODAL')
            ->assertViewHas('lops', fn ($lops) => ! $lops->getCollection()->sole()->relationLoaded('boqItems'));
        $this->get(route('program.pt2', ['lop_id' => $regularLop, 'modal' => 1]))->assertOk()
            ->assertSee('LOP from Regular PT2')->assertDontSee('<html', false);
        $this->get(route('program.pt2-untsel', ['lop_id' => $untselLop, 'modal' => 1]))->assertOk()
            ->assertSee('BOQ-UNTSEL-MODAL')->assertSee('LOP from UNTSEL');
        $this->get(route('program.pt2', ['lop_id' => $untselLop, 'modal' => 1]))->assertNotFound();
        $this->get(route('admin.pt2.review', $untselLop))->assertForbidden();
        $this->get(route('pt2.timeline', $untselLop))->assertForbidden();

        $this->get(route('dashboard'))->assertOk()->assertSee('Dashboard Monitoring')
            ->assertViewIs('admin.dashboard')->assertSee('BOQ Ready')->assertSee('Sudah Assign')
            ->assertSee('Matriks Progress per Kategori Project')
            ->assertDontSee('Matriks Progress Project PT 2')
            ->assertDontSee('Matriks Progress Project PT 2 UNTSEL')
            ->assertViewHas('categoryTotals', ['PT 3' => 3, 'PT 2' => 1, 'PT 2 UNTSEL' => 1])
            ->assertViewHas('totals', fn ($totals) => $totals['go_deploy'] === 1 && $totals['golive'] === 0);
        $this->get(route('dashboard', ['category' => 'PT 2 UNTSEL', 'branch' => 'KUPANG', 'status' => 'fi_ogp_golive']))
            ->assertOk()->assertViewHas('categoryTotals', ['PT 3' => 0, 'PT 2' => 0, 'PT 2 UNTSEL' => 1])
            ->assertViewHas('boqReady', 1)->assertViewHas('assignedLop', 1);
        $this->getJson(route('dashboard', ['category' => 'PT 3', 'detail' => 'go_deploy']))->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('rows.0.lop_name', 'LOP Waiting Verification');
        foreach (['fi_ogp_golive', 'finish_phase', 'assigned', 'boq_ready'] as $detail) {
            $this->getJson(route('dashboard', [
                'category' => 'PT 2 UNTSEL', 'region' => 'BALNUS', 'branch' => 'KUPANG', 'detail' => $detail,
            ]))->assertOk()->assertJsonPath('count', 1)->assertJsonPath('rows.0.lop_id', $untselLop)
                ->assertJsonPath('rows.0.status_label', 'Menunggu Verifikasi SDI');
        }

        $this->actingAs($waspangTif)->get(route('dashboard'))->assertOk()
            ->assertViewIs('admin.dashboard')->assertViewHas('branchDashboard', true)->assertViewHas('totalLop', 0);
        $this->get(route('pt3.preparation.kml-form', $managed->lop_id))->assertForbidden();
        $this->get(route('program.pt2-untsel'))->assertForbidden();

        DB::table('roles')->insertOrIgnore([
            ['code' => 'pm', 'name' => 'PM'],
            ['code' => 'tif', 'name' => 'TIF'],
            ['code' => 'super_tif', 'name' => 'Super TIF'],
        ]);
        $this->actingAs($this->account('pm'))->get(route('pm.dashboard'))->assertOk()
            ->assertViewIs('pm.dashboard')->assertSee('Report Deployment PT 2 UNTSEL')
            ->assertDontSee('Matriks Progress Project PT 2')
            ->assertDontSee('Matriks Progress Project PT 2 UNTSEL')
            ->assertViewHas('categoryTotals', ['PT 3' => 3, 'PT 2' => 1, 'PT 2 UNTSEL' => 1])
            ->assertViewHas('stageCube', fn ($rows) => $rows->firstWhere('program', 'PT 2 UNTSEL')['fi_ogp_golive'] === 1)
            ->assertSee(route('program.pt2-untsel.export'));
        $this->actingAs($this->account('tif'))->get(route('pm.dashboard'))->assertOk()
            ->assertSee('Report Deployment PT 2 UNTSEL')->assertDontSee('Matriks Progress Project PT 2');
        $this->actingAs($this->account('super_tif'))->get(route('dashboard'))->assertOk()
            ->assertViewIs('super_tif.dashboard')->assertSee('Matriks Progress per Kategori Project')
            ->assertDontSee('Matriks Progress Project PT 2')->assertDontSee('Matriks Progress Project PT 2 UNTSEL');
    }

    public function test_admin_tif_can_upload_ihld_in_all_three_project_categories(): void
    {
        $admin = $this->account('admin_tif');
        foreach (['admin_tif', 'superadmin'] as $role) {
            $this->actingAs($role === 'admin_tif' ? $admin : $this->account($role));
            foreach (['admin.import.pid', 'admin.import.boq'] as $routeName) {
                $this->get(route($routeName))->assertOk()
                    ->assertSee('name="project_type" value="internal"', false)
                    ->assertSee('name="project_type" value="pt2"', false)
                    ->assertSee('name="project_type" value="pt2_untsel"', false);
            }
        }

        $this->actingAs($admin);
        foreach (['internal', 'pt2', 'pt2_untsel'] as $category) {
            $ihld = 'IHLD-'.strtoupper($category);
            $upload = UploadedFile::fake()->createWithContent('ihld.csv', "id_ihld,nama_lop,branch\n{$ihld},LOP,KUPANG\n");
            $this->post(route('admin.import.pid.upload'), ['file' => $upload, 'project_type' => $category])
                ->assertRedirect()->assertSessionHasNoErrors();
            $import = ImportProcess::where('project_type', $category)->sole();
            $this->assertSame('ihld', data_get($import->summary, 'options.identity'));
            Queue::assertPushed(\App\Jobs\ProcessPidImportJob::class, fn ($job) => $job->importId === $import->getKey());
            app(PidImportService::class)->process($import);
            $this->assertSame(ImportProcess::STATUS_COMPLETED, $import->fresh()->status);
            if ($category === 'internal') {
                $this->assertDatabaseHas('lops', ['id_ihld' => $ihld]);
            } else {
                $lop = Pt2Lop::where('id_ihld', $ihld)->sole();
                $this->assertSame($category === 'pt2' ? 'PT 2' : 'PT 2 UNTSEL', $lop->project->program);
            }
        }

        $untselImport = ImportProcess::where('project_type', 'pt2_untsel')->sole();
        $this->actingAs($this->account('admin_tif'))->getJson(route('admin.import.pid.status', $untselImport->uuid))
            ->assertNotFound();
    }

    public function test_admin_tif_can_import_pt3_project_then_boq_from_the_project_page(): void
    {
        $admin = $this->account('admin_tif');
        $projectImportUrl = route('admin.import.pid', ['project_type' => 'internal']);
        $this->actingAs($admin)->get(route('program.pt3'))->assertOk()
            ->assertSee('href="'.$projectImportUrl.'"', false)
            ->assertSee('href="'.route('admin.import.boq').'"', false)
            ->assertSeeText('Bulk Import Project')
            ->assertSeeText('Bulk Import BOQ');
        $this->get($projectImportUrl)->assertOk()
            ->assertSeeInOrder(['Bulk Import Project</h1>', 'Unduh Template PT3', 'Kategori Project'], false)
            ->assertSee('name="project_type" value="internal"', false);
        $this->get(route('admin.import.boq'))->assertOk()
            ->assertSeeInOrder(['Bulk Import BOQ', 'Download Template', 'Kategori Project'])
            ->assertSee('name="project_type" value="internal"', false);
        $template = $this->get(route('admin.import.boq.template'))->assertDownload('template_import_boq.xlsx');
        Storage::disk('local')->put('boq-template.xlsx', $template->streamedContent());
        $downloaded = IOFactory::load(Storage::disk('local')->path('boq-template.xlsx'));
        $this->assertSame('ID_IHLD_001', $downloaded->getActiveSheet()->getCell('B1')->getValue());
        $downloaded->disconnectWorksheets();

        $ihld = UploadedFile::fake()->createWithContent('ihld.csv', "id_ihld,nama_lop,branch\nADMIN-TIF-PT3,LOP Admin TIF,KUPANG\n");
        $this->post(route('admin.import.pid.upload'), ['file' => $ihld, 'project_type' => 'internal'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $projectImport = ImportProcess::where('import_type', ImportProcess::TYPE_PID)->sole();
        app(PidImportService::class)->process($projectImport);
        $lop = Lop::where('id_ihld', 'ADMIN-TIF-PT3')->sole();

        $externalProject = DB::table('projects')->insertGetId([
            'customer_id' => 1, 'project_name' => 'Konstruksi lain', 'program' => 'KONSTRUKSI EKSTERNAL', 'branch' => 'KUPANG',
        ]);
        $external = Lop::create([
            'project_id' => $externalProject, 'id_ihld' => 'EXTERNAL-BOQ',
            'lop_name' => 'Konstruksi lain', 'branch' => 'KUPANG', 'status_progress' => 'inisiasi',
        ]);

        $file = $this->boqUploadFile([
            ['DESIGNATOR', $lop->id_ihld, $external->id_ihld],
            ['M-CABLE', 10, 20],
        ]);
        $fields = ['file' => $file, 'mapping_by' => 'id_ihld', 'package_id' => 1];

        $this->post(route('admin.import.boq.upload'), $fields + ['project_type' => 'external'])
            ->assertSessionHasErrors('project_type');
        $this->post(route('admin.import.boq.upload'), $fields + ['project_type' => 'internal'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $boqImport = ImportProcess::where('import_type', ImportProcess::TYPE_BOQ)->sole();
        Queue::assertPushed(\App\Jobs\ProcessBoqImportJob::class, fn ($job) => $job->importId === $boqImport->getKey());
        app(\App\Services\Imports\BoqImportService::class)->process($boqImport);
        $this->getJson(route('admin.import.boq.status', $boqImport->uuid))
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.created_count', 1);
        $this->assertDatabaseHas('boq_items', ['lop_id' => $lop->getKey(), 'quantity_plan' => 10]);
        $this->assertDatabaseMissing('boq_items', ['lop_id' => $external->getKey()]);
        $this->assertSame('go_deploy', $lop->fresh()->status_progress);
    }

    public function test_admin_tif_boq_matches_pt2_and_untsel_by_category_and_area(): void
    {
        $admin = $this->account('admin_tif');
        $superadmin = $this->account('superadmin');
        DB::table('ihld_locations')->insert(['area_id' => 4, 'region' => 'JABAR', 'branch' => 'BANDUNG']);
        $kupang = ['Open', 'PT2-AERIAL', 'LOP BOQ Sama', 'KUPANG', 'TIF', 'JPP', '1',
            'REGIONAL III', 'WITEL', 'WITEL LAMA', 'KPN', 1000, 8, 'AREA 3', 'BALNUS', 'KUPANG'];
        $bandung = array_replace($kupang, [10 => 'BDG', 13 => 'AREA 4', 14 => 'JABAR', 15 => 'BANDUNG']);

        foreach (ImportProcess::PT2_CATEGORIES as $category) {
            $this->importWorkbook($superadmin, $category, [
                array_replace($kupang, [3 => "KUPANG-{$category}"]),
                array_replace($bandung, [3 => "BANDUNG-{$category}"]),
            ]);
        }

        foreach (['pt2' => 2.5, 'pt2_untsel' => 7.5] as $category => $volume) {
            $lop = Pt2Lop::where('id_ihld', "KUPANG-{$category}")->sole();
            $outsideLopId = Pt2Lop::where('id_ihld', "BANDUNG-{$category}")->sole()->getKey();
            $this->actingAs($admin)->post(route('admin.import.boq.upload'), [
                'file' => $this->boqUploadFile([
                    ['DESIGNATOR', 'LOP BOQ Sama', 'LOP Tidak Ada'],
                    ['M-CABLE', $volume, 1],
                ]),
                'mapping_by' => 'lop_name',
                'package_id' => 1,
                'project_type' => $category,
            ])->assertRedirect()->assertSessionHasNoErrors();

            $boqImport = ImportProcess::where('import_type', ImportProcess::TYPE_BOQ)->where('project_type', $category)->sole();
            app(\App\Services\Imports\BoqImportService::class)->process($boqImport);
            $this->getJson(route('admin.import.boq.status', $boqImport->uuid))->assertOk()
                ->assertJsonPath('data.project_type', $category)
                ->assertJsonPath('data.created_count', 1);
            $this->assertDatabaseHas('pt2_boq_items', ['pt2_lop_id' => $lop->getKey(), 'quantity_plan' => $volume]);
            $this->assertDatabaseMissing('pt2_boq_items', ['pt2_lop_id' => $outsideLopId]);
            $this->get(route('admin.import.boq.errors.download', $boqImport->uuid))->assertOk();
        }

        $this->assertDatabaseCount('pt2_boq_items', 2);
        $this->actingAs($this->account('admin_tif'))->getJson(route('admin.import.boq.status', $boqImport->uuid))
            ->assertNotFound();
        $this->get(route('admin.import.boq.errors.download', $boqImport->uuid))->assertNotFound();
    }

    private function boqUploadFile(array $rows): UploadedFile
    {
        $path = Storage::disk('local')->path('boq-upload-'.uniqid().'.xlsx');
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->fromArray($rows);
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('boq-upload.xlsx', file_get_contents($path));
    }

    public function test_admin_tif_can_see_all_branches_in_its_area_and_cannot_access_another_area(): void
    {
        (require database_path('migrations/2026_12_10_140000_create_area_region_branch_masters.php'))->up();
        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->up();
        DB::table('areas')->insert(['id_area' => 2, 'code' => '4', 'name' => 'Area 4']);
        DB::table('ihld_locations')->insert(['area_id' => 4, 'region' => 'JABAR', 'branch' => 'BANDUNG']);
        $admin = User::create([
            'name' => 'Admin Area 3', 'username' => 'admin-area-3', 'role' => 'admin_tif', 'area_id' => 1,
        ])->fresh();
        $superadmin = $this->account('superadmin');
        $kupang = ['Open', 'PT3-AERIAL', 'LOP Kupang Area 3', 'AREA3-KPG', 'TIF', 'JPP', '1',
            'REGIONAL III', 'WITEL', 'WITEL LAMA', 'KPN', 1000, 8, 'AREA 3', 'BALNUS', 'KUPANG'];
        $surabaya = array_replace($kupang, [2 => 'LOP Surabaya Area 3', 3 => 'AREA3-SBY', 10 => 'SBY', 14 => 'JATIM', 15 => 'SURABAYA']);
        $bandung = array_replace($kupang, [2 => 'LOP Bandung Area 4', 3 => 'AREA4-BDG', 10 => 'BDG', 13 => 'AREA 4', 14 => 'JABAR', 15 => 'BANDUNG']);
        $this->importWorkbook($superadmin, 'internal', [$kupang, $surabaya, $bandung]);
        $outside = Lop::where('id_ihld', 'AREA4-BDG')->sole();

        // The imported Area remains authoritative when the legacy branch text is stale.
        $outside->update(['branch' => 'KUPANG']);
        foreach (['pt2', 'pt2_untsel'] as $category) {
            $this->importWorkbook($superadmin, $category, [
                array_replace($kupang, [1 => 'PT2-AERIAL', 2 => "Kupang {$category}", 3 => "AREA3-{$category}"]),
                array_replace($bandung, [1 => 'PT2-AERIAL', 2 => "Bandung {$category}", 3 => "AREA4-{$category}"]),
            ]);
        }

        $this->actingAs($admin)->get(route('program.pt3'))->assertOk()
            ->assertSee('LOP Kupang Area 3')->assertSee('LOP Surabaya Area 3')->assertDontSee('LOP Bandung Area 4');
        $this->get(route('program.pt2'))->assertOk()->assertSee('Kupang pt2')->assertDontSee('Bandung pt2');
        $this->get(route('program.pt2-untsel'))->assertOk()->assertSee('Kupang pt2_untsel')->assertDontSee('Bandung pt2_untsel');
        $this->get(route('dashboard'))->assertOk()->assertSee('Semua Region dan Branch')
            ->assertViewHas('categoryTotals', ['PT 3' => 2, 'PT 2' => 1, 'PT 2 UNTSEL' => 1]);
        $this->getJson(route('dashboard', ['detail' => 'total']))->assertOk()->assertJsonPath('count', 4);
        $this->get(route('admin.data-ihld.show', ['pt3', $outside->getKey()]))->assertNotFound();
        $this->get(route('pt3.preparation.show', $outside->getKey()))->assertNotFound();
        $this->get(route('pt3.preparation.kml-form', $outside->getKey()))->assertNotFound();
        $this->delete(route('pt3.preparation.kml.destroy', $outside->getKey()), ['kml_version' => str_repeat('a', 64)])->assertNotFound();
        $outsidePt2 = \App\Models\Pt2Lop::where('id_ihld', 'AREA4-pt2')->sole();
        $this->get(route('program.pt2', ['lop_id' => $outsidePt2->getKey(), 'modal' => 1]))->assertNotFound();

        $blocked = array_replace($bandung, [3 => 'AREA4-BLOCKED']);
        $import = $this->importWorkbook($admin, 'internal', [$blocked]);
        $this->assertSame(1, $import->invalid_rows);
        $this->assertDatabaseMissing('lops', ['id_ihld' => 'AREA4-BLOCKED']);
        $this->uploadBoq($admin, 'AREA4-BDG', 10);
        $this->assertDatabaseMissing('boq_items', ['lop_id' => $outside->getKey()]);
    }

    public function test_superadmin_can_import_pt3_pt2_or_pt2_untsel_from_one_page(): void
    {
        $superadmin = $this->account('superadmin');
        $importPage = route('admin.import.pid', ['project_type' => 'internal']);
        $this->actingAs($superadmin)->get(route('admin.import.pid'))->assertOk()
            ->assertSee('Bulk Import Project')
            ->assertSee('name="project_type" value="internal"', false)
            ->assertSee('name="project_type" value="pt2"', false)
            ->assertSee('name="project_type" value="pt2_untsel"', false)
            ->assertDontSee('name="project_type" value="external"', false)
            ->assertDontSee('Background Queue');
        $this->get(route('pt3.preparation.import.index'))->assertRedirect($importPage);
        $this->get(route('admin.data-ihld'))->assertOk()->assertSee('Data ID IHLD');
        $this->get($importPage)->assertOk()->assertSee('Unduh Template PT3');
        $this->get(route('admin.import.pid', ['project_type' => 'pt2']))->assertOk()->assertSee('Unduh Template PT2');
        $this->get(route('admin.import.pid', ['project_type' => 'pt2_untsel']))->assertOk()->assertSee('Unduh Template PT2 UNTSEL');
        $this->get(route('pt3.preparation.template'))->assertDownload('template-id-ihld-pt3.xlsx');
        $this->get(route('admin.import.pid.template'))->assertDownload('template-id-ihld-pt2.xlsx');
        $this->get(route('admin.import.pid.template', ['project_type' => 'pt2_untsel']))->assertDownload('template-id-ihld-pt2-untsel.xlsx');

        $upload = UploadedFile::fake()->createWithContent('ihld.csv', "id_ihld,nama_lop,branch\nIHLD-1,LOP,KUPANG\n");
        $this->post(route('admin.import.pid.upload'), ['file' => $upload, 'project_type' => 'internal'])->assertSessionHasNoErrors();
        $import = ImportProcess::where('project_type', 'internal')->firstOrFail();
        $this->assertSame('ihld', data_get($import->summary, 'options.identity'));
        $this->assertSame($superadmin->getKey(), $import->uploaded_by);
        $this->get(route('admin.import.pid.status', $import->uuid))->assertOk();
        $this->get(route('pt3.preparation.import.status', $import->uuid))->assertOk();
        $pt2 = UploadedFile::fake()->createWithContent('pt2.csv', "id_ihld,nama_lop,branch\nIHLD-2,LOP PT2,KUPANG\n");
        $this->post(route('admin.import.pid.upload'), ['file' => $pt2, 'project_type' => 'pt2'])->assertSessionHasNoErrors();
        $pt2Import = ImportProcess::where('project_type', 'pt2')->firstOrFail();
        $this->assertSame('ihld', data_get($pt2Import->summary, 'options.identity'));
        $this->get(route('admin.import.pid.status', $pt2Import->uuid))->assertOk();
        $this->get(route('pt3.preparation.import.status', $pt2Import->uuid))->assertNotFound();
        $this->post(route('admin.import.pid.upload'), ['file' => $pt2, 'project_type' => 'pt2_untsel'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('import_processes', ['project_type' => 'pt2_untsel']);
        $this->post(route('admin.import.pid.upload'), ['file' => $pt2, 'project_type' => 'external'])->assertSessionHasErrors('project_type');
        $this->assertDatabaseCount('import_processes', 3);
        $this->post(route('pt3.preparation.review', 1), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_mitra_pt2_untsel_has_a_ten_megabyte_limit_per_evidence_file(): void
    {
        Storage::fake('public');
        $mitra = $this->account('waspang');
        $projectId = DB::table('pt2_projects')->insertGetId(['project_name' => 'PT2 UNTSEL', 'program' => 'PT 2 UNTSEL']);
        $lopId = DB::table('pt2_lops')->insertGetId([
            'pt2_project_id' => $projectId, 'lop_name' => 'Eviden PT2 UNTSEL',
            'status_progress' => 'survey',
        ]);
        DB::table('pt2_assignments')->insert([
            'pt2_project_id' => $projectId, 'pt2_lop_id' => $lopId, 'teknisi_id' => $mitra->getKey(),
        ]);

        $upload = route('teknisi.pt2.storeStep1Eviden', $lopId);
        $this->actingAs($mitra)->from($upload)->post($upload, [
            'evidences' => ['route' => [UploadedFile::fake()->image('terlalu-besar.jpg')->size(10241)]],
        ])->assertSessionHasErrors(['evidences.route.0' => 'Ukuran setiap berkas eviden maksimal 10 MB.']);
        $this->assertDatabaseMissing('pt2_evidences', ['pt2_lop_id' => $lopId]);

        $this->post($upload, [
            'evidences' => ['route' => [
                UploadedFile::fake()->image('survey.jpg')->size(10240),
                UploadedFile::fake()->image('survey-kedua.jpg')->size(10240),
            ]],
        ])->assertRedirect(route('teknisi.pt2.step2Eviden', $lopId))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pt2_evidences', 2);
        $this->assertDatabaseHas('pt2_evidences', [
            'pt2_lop_id' => $lopId, 'stage' => 'persiapan', 'evidence_type' => 'route', 'status' => 'pending',
        ]);
        Storage::disk('public')->assertExists(DB::table('pt2_evidences')->where('pt2_lop_id', $lopId)->value('file_path'));
    }

    public function test_pt2_import_keys_by_ihld_and_keeps_untsel_separate(): void
    {
        $this->actingAs($this->account('superadmin'));
        $this->processPt2Import('pt2', "001,LOP Asli,KUPANG,PID-1\n002,LOP Kedua,KUPANG,PID-1\n");
        DB::table('pt2_lops')->where('id_ihld', '001')->update(['status_progress' => 'survey']);
        $reimport = $this->processPt2Import('pt2', "001,Judul Baru,MATARAM,PID-9\n");
        $this->assertSame(1, $reimport->unchanged_count);
        $untsel = $this->processPt2Import('pt2_untsel', "003,LOP UNTSEL,FLORES,\n001,Konflik,KUPANG,\n");
        $this->assertSame(1, $untsel->invalid_rows);
        $this->assertDatabaseHas('import_processes_errors', ['error_code' => 'ihld_category_conflict', 'id_ihld' => '001']);
        $this->assertDatabaseCount('pt2_lops', 3);
        $this->assertDatabaseHas('pt2_lops', ['id_ihld' => '001', 'pid_sap' => 'PID-1', 'lop_name' => 'LOP Asli', 'status_progress' => 'survey']);
        $id = DB::table('pt2_lops')->where('id_ihld', '003')->value('pt2_project_id');
        $this->assertDatabaseHas('pt2_projects', ['id_pt2_project' => $id, 'program' => 'PT 2 UNTSEL', 'pid_sap' => null]);
    }

    public function test_boq_form_hides_exbis_and_upload_rejects_it(): void
    {
        $this->actingAs($this->account('superadmin'))->get(route('admin.import.boq'))->assertOk()
            ->assertSeeInOrder(['Bulk Import BOQ', 'Download Template', 'Kategori Project'])
            ->assertSee('PKG-1 - Package PT3')
            ->assertDontSee('value="external"', false)
            ->assertDontSee('Background Queue');
        $file = UploadedFile::fake()->create('boq.xlsx', 12, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->post(route('admin.import.boq.upload'), [
            'file' => $file, 'mapping_by' => 'id_ihld', 'project_type' => 'external', 'package_id' => 1,
        ])->assertSessionHasErrors('project_type');
        $this->assertDatabaseCount('import_processes', 0);
    }

    private function processPt2Import(string $category, string $rows): ImportProcess
    {
        $file = UploadedFile::fake()->createWithContent('pt2.csv', "id_ihld,nama_lop,branch,pid_sap\n".$rows);
        $this->post(route('admin.import.pid.upload'), ['file' => $file, 'project_type' => $category])->assertSessionHasNoErrors();
        $import = ImportProcess::latest('id_import')->firstOrFail();
        app(PidImportService::class)->process($import);
        $this->assertSame('completed', $import->fresh()->status);

        return $import->fresh();
    }

    public function test_inbox_loads_one_page_without_querying_relationships_per_lop(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $rows = implode('', array_map(fn ($id) => "IHLD-{$id},LOP {$id},KUPANG\n", range(1, 25)));
        $this->importIhld($admin, $rows);
        Pt3Preparation::query()->update(['review_status' => 'pending']);

        DB::enableQueryLog();
        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(10, count($queries));
        $this->assertCount(1, array_filter($queries, fn ($query) => str_contains($query['query'], 'from "lops"')));
    }

    public function test_master_ihld_deletion_is_scoped_to_the_selected_lop_and_category(): void
    {
        $admin = $this->account('admin_tif');
        $outsider = $this->account('admin_tif');
        $outsider->update(['area_id' => 4]);
        $preparation = $this->importIhld($admin, "DELETE-PT3,LOP Hapus,KUPANG\n");
        $lop = $preparation->lop;
        $sibling = DB::table('lops')->insertGetId([
            'id_ihld' => 'KEEP-PT3', 'project_id' => $lop->project_id, 'status_progress' => 'inisiasi',
        ], 'id_lop');
        DB::table('boq_items')->insert([
            ['lop_id' => $lop->getKey(), 'project_id' => $lop->project_id, 'quantity_plan' => 2],
            ['lop_id' => $sibling, 'project_id' => $lop->project_id, 'quantity_plan' => 3],
        ]);
        $route = route('admin.data-ihld.destroy', ['pt3', $lop->getKey()]);

        $this->actingAs($this->account('officer'))->delete($route)->assertForbidden();
        $this->actingAs($outsider)->delete($route)->assertNotFound();
        $this->actingAs($admin)->get(route('admin.data-ihld'))->assertOk()
            ->assertSee('title="Hapus LOP"', false)->assertSee('Ya, hapus');
        $this->actingAs($admin)->delete($route)->assertSessionHas('master_delete_success');
        $this->assertDatabaseMissing('lops', ['id_lop' => $lop->getKey()]);
        $this->assertDatabaseMissing('pt3_preparations', ['lop_id' => $lop->getKey()]);
        $this->assertDatabaseMissing('lop_ihld_metadata', ['lop_id' => $lop->getKey()]);
        $this->assertDatabaseMissing('boq_items', ['lop_id' => $lop->getKey()]);
        $this->assertDatabaseHas('boq_items', ['lop_id' => $sibling]);
        $this->assertDatabaseHas('projects', ['id_project' => $lop->project_id]);
    }

    public function test_master_ihld_deletion_checks_pt2_program_and_removes_related_work(): void
    {
        $superadmin = $this->account('superadmin');
        DB::table('pt2_projects')->insert(['id_pt2_project' => 1, 'program' => \App\Models\Pt2Project::PROGRAM_UNTSEL]);
        DB::table('pt2_lops')->insert(['id_pt2_lop' => 1, 'pt2_project_id' => 1, 'status_progress' => 'inisiasi', 'id_ihld' => 'DELETE-UNTSEL']);
        DB::table('pt2_boq_items')->insert(['pt2_lop_id' => 1, 'pt2_project_id' => 1, 'quantity_plan' => 8]);

        $route = route('admin.data-ihld.destroy', ['pt2_untsel', 1]);
        $this->actingAs($superadmin)->delete(route('admin.data-ihld.destroy', ['pt2', 1]))->assertNotFound();
        DB::table('pt2_assignments')->insert(['id_pt2_assignment' => 1, 'pt2_lop_id' => 1, 'pt2_project_id' => 1]);
        DB::table('pt2_evidences')->insert(['pt2_lop_id' => 1, 'pt2_project_id' => 1, 'file_path' => 'evidences/pt2/target.jpg']);
        Storage::disk('public')->put('evidences/pt2/target.jpg', 'photo');

        $this->delete($route)->assertSessionHas('master_delete_success');
        $this->assertDatabaseMissing('pt2_lops', ['id_pt2_lop' => 1]);
        $this->assertDatabaseMissing('pt2_boq_items', ['pt2_lop_id' => 1]);
        $this->assertDatabaseMissing('pt2_evidences', ['pt2_lop_id' => 1]);
        $this->assertDatabaseMissing('pt2_assignments', ['pt2_lop_id' => 1]);
        $this->assertDatabaseHas('pt2_projects', ['id_pt2_project' => 1]);
        Storage::disk('public')->assertMissing('evidences/pt2/target.jpg');
    }

    public function test_data_boq_opens_and_limits_totals_to_the_selected_branch(): void
    {
        DB::statement('ALTER TABLE lops ADD COLUMN pid_sap TEXT');
        DB::table('designator_package_prices')->insert(['designator_id' => 1, 'package_id' => 1, 'price' => 12500.50]);
        (require database_path('migrations/2026_12_10_140000_create_area_region_branch_masters.php'))->up();
        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->up();
        (require database_path('migrations/2026_12_12_120000_add_location_scope_to_users.php'))->up();
        $admin = $this->account('admin_tif');
        $this->importIhld($admin, "BOQ-KUPANG,BOQ Dalam Wilayah,KUPANG\nBOQ-FLORES,BOQ Luar Wilayah,FLORES\n");
        $this->uploadBoq($admin, 'BOQ-KUPANG', 10);
        $this->uploadBoq($admin, 'BOQ-FLORES', 20);

        foreach ([$admin, $this->account('superadmin')] as $account) {
            $account->update(['area_id' => 1, 'location_scope' => ['region_ids' => [3], 'branch_ids' => [15]]]);
            $this->actingAs($account)->get(route('admin.data-boq'))
                ->assertOk()
                ->assertSee('BOQ Dalam Wilayah')
                ->assertDontSee('BOQ Luar Wilayah')
                ->assertSee('"unit_price":"Rp 12.501"', false)
                ->assertSee('"total_price":"Rp 125.005"', false)
                ->assertViewHas('totalLopBoq', 1)
                ->assertViewHas('belumAssign', 1);

            $path = $this->get(route('admin.data-boq.export'))
                ->assertDownload()->baseResponse->getFile()->getPathname();
            try {
                $sheet = IOFactory::load($path)->getActiveSheet();
                $this->assertSame('BOQ-KUPANG', (string) $sheet->getCell('E2')->getValue());
                $this->assertSame(2, $sheet->getHighestDataRow());
            } finally {
                unlink($path);
            }
        }
    }

    public function test_khs_template_import_and_manual_prices_use_whole_rupiah(): void
    {
        DB::statement('ALTER TABLE designator_package_prices ADD COLUMN created_at TEXT');
        DB::statement('ALTER TABLE designator_package_prices ADD COLUMN updated_at TEXT');
        DB::table('designators')->where('id_designator', 1)->update(['type' => 'material']);
        DB::table('packages')->insert(['id_package' => 2, 'customer_id' => 2, 'package_name' => 'Paket lain']);
        DB::table('packages')->insert(['id_package' => 3, 'customer_id' => 1, 'package_name' => 'Paket pembanding']);
        $this->actingAs($this->account('superadmin'));

        $template = $this->get(route('designator-prices.template'))
            ->assertDownload('template-khs.csv')->streamedContent();
        $this->assertSame("designator,price,type\n", $template);

        $this->post(route('designator-prices.import'), [
            'customer_id' => 1, 'package_id' => 1,
            'file' => UploadedFile::fake()->createWithContent('harga.csv', $template."M-CABLE,12500,material\n"),
        ])->assertRedirect(route('designator-prices.index', ['customer_id' => 1, 'package_id' => 1]))
            ->assertSessionHas('success', 'Impor KHS selesai. 1 data baru, 0 diperbarui, 0 tetap.');
        $this->assertDatabaseHas('designator_package_prices', ['designator_id' => 1, 'package_id' => 1, 'price' => 12500]);
        DB::table('designator_package_prices')->insert([
            'designator_id' => 1, 'package_id' => 3, 'price' => 99000,
        ]);

        $this->post(route('designator-prices.import'), [
            'customer_id' => 1, 'package_id' => 1,
            'file' => UploadedFile::fake()->createWithContent('excel.csv', "\xEF\xBB\xBFsep=;\r\nDESIGNATOR;PRICE;TYPE\r\nM-CABLE;Rp 15.750;MATERIAL\r\n"),
        ])->assertSessionHas('success', 'Impor KHS selesai. 0 data baru, 1 diperbarui, 0 tetap.');
        $this->assertSame('15750', DB::table('designator_package_prices')->where('id_price', 1)
            ->where('designator_id', 1)->where('package_id', 1)->value('price'));
        $this->assertDatabaseHas('designator_package_prices', ['designator_id' => 1, 'package_id' => 3, 'price' => 99000]);
        $this->assertDatabaseCount('designator_package_prices', 2);
        $this->get(route('designator-prices.index', ['customer_id' => 1, 'package_id' => 1, 'search' => 'M-CABLE']))
            ->assertOk()->assertSee('15.750')->assertDontSee('99.000')->assertDontSee('15.750,00');

        $this->post(route('designator-prices.import'), [
            'customer_id' => 1, 'package_id' => 1,
            'file' => UploadedFile::fake()->createWithContent('harga.csv', $template."M-CABLE,15750,material\n"),
        ])->assertSessionHas('success', 'Impor KHS selesai. 0 data baru, 0 diperbarui, 1 tetap.');

        $this->post(route('designator-prices.import'), [
            'customer_id' => 1, 'package_id' => 1,
            'file' => UploadedFile::fake()->createWithContent('salah.csv', "designator;price\nM-CABLE;18000\nM-CABLE;12500,50\n"),
        ])->assertSessionHasErrors('file');
        $this->assertDatabaseHas('designator_package_prices', ['designator_id' => 1, 'package_id' => 1, 'price' => 15750]);

        $this->post(route('designator-prices.import'), [
            'customer_id' => 1, 'package_id' => 2,
            'file' => UploadedFile::fake()->createWithContent('harga.csv', $template."M-CABLE,12500,material\n"),
        ])->assertSessionHasErrors('package_id');

        $this->put(route('designator-prices.update', 1), [
            'designator_id' => 1, 'package_id' => 1, 'price' => '12500.50',
        ])->assertSessionHasErrors('price');
        $this->put(route('designator-prices.update', 1), [
            'designator_id' => 1, 'package_id' => 1, 'price' => '12500',
        ])->assertSessionHas('success');
        $this->get(route('designator-prices.index'))->assertOk()
            ->assertSee('Download Template CSV')
            ->assertSee('Rp 12.500')
            ->assertDontSee('12.500,00');
    }

    public function test_admin_tif_can_add_and_delete_a_designator_on_the_selected_lop_in_scope(): void
    {
        DB::statement('ALTER TABLE lops ADD COLUMN pid_sap TEXT');
        (require database_path('migrations/2026_12_10_140000_create_area_region_branch_masters.php'))->up();
        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->up();
        (require database_path('migrations/2026_12_12_120000_add_location_scope_to_users.php'))->up();
        $admin = $this->account('admin_tif');
        $this->importIhld($admin, "BOQ-SIBLING,LOP Pertama,KUPANG\nBOQ-TARGET,LOP Terpilih,KUPANG\nBOQ-OUTSIDE,LOP Luar Wilayah,FLORES\n");
        $first = Lop::where('id_ihld', 'BOQ-SIBLING')->firstOrFail();
        $target = Lop::where('id_ihld', 'BOQ-TARGET')->firstOrFail();
        $outside = Lop::where('id_ihld', 'BOQ-OUTSIDE')->firstOrFail();
        $target->update(['project_id' => $first->project_id]);
        $this->uploadBoq($admin, $target->id_ihld, 10);
        $admin->update(['area_id' => 1, 'location_scope' => ['region_ids' => [3], 'branch_ids' => [15]]]);
        DB::table('designators')->insert([
            ['id_designator' => 2, 'customer_id' => 1, 'designator' => 'M-ADD', 'item_name' => 'Designator Tambahan'],
            ['id_designator' => 3, 'customer_id' => 2, 'designator' => 'M-OTHER', 'item_name' => 'Designator Customer Lain'],
        ]);
        $store = route('admin.data-boq.items.store');
        $data = ['lop_id' => $target->getKey(), 'designator_id' => 2, 'quantity_plan' => 5];

        $this->actingAs($admin)->get(route('admin.data-boq'))->assertOk()
            ->assertSee($store)->assertSee('Designator Tambahan')->assertDontSee('Designator Customer Lain');
        $this->post($store, ['lop_id' => $outside->getKey()] + $data)->assertNotFound();
        $this->post($store, ['designator_id' => 3] + $data)->assertSessionHas('boq_item_error');
        $this->post($store, $data)->assertSessionHas('boq_item_success')->assertSessionHas('reopen_lop', $target->getKey());
        $this->post($store, $data)->assertSessionHas('boq_item_error');
        $this->assertDatabaseMissing('boq_items', ['lop_id' => $first->getKey(), 'designator_id' => 2]);
        $item = DB::table('boq_items')->where(['lop_id' => $target->getKey(), 'designator_id' => 2])->sole();
        $this->assertEquals(5, $item->quantity_plan);

        $delete = route('admin.data-boq.destroy', [$target->getKey(), $item->id_boq]);
        $evidenceId = DB::table('evidences')->insertGetId(['lop_id' => $target->getKey(), 'project_id' => $target->project_id], 'id_evidence');
        $this->delete($delete)->assertSessionHas('master_delete_error');
        DB::table('evidences')->where('id_evidence', $evidenceId)->delete();
        $this->delete($delete)->assertSessionHas('master_delete_success');
        $this->assertDatabaseMissing('boq_items', ['id_boq' => $item->id_boq]);
        $this->assertDatabaseHas('boq_items', ['lop_id' => $target->getKey(), 'designator_id' => 1]);
    }

    public function test_master_boq_deletion_protects_evidence_and_reopens_preparation_when_plan_is_empty(): void
    {
        DB::statement('ALTER TABLE evidences ADD COLUMN boq_item_id INTEGER');
        $admin = $this->account('admin_tif');
        $outsider = $this->account('admin_tif');
        $outsider->update(['area_id' => 4]);
        $preparation = $this->importIhld($admin, "DELETE-BOQ,LOP Uji BOQ,KUPANG\n");
        $lop = $preparation->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $item = DB::table('boq_items')->where('lop_id', $lop->getKey())->first();
        $started = $preparation->fresh()->go_deploy_started_at;
        $sibling = DB::table('lops')->insertGetId([
            'id_ihld' => 'KEEP-BOQ', 'project_id' => $lop->project_id, 'status_progress' => 'inisiasi',
        ], 'id_lop');
        $siblingItem = DB::table('boq_items')->insertGetId([
            'lop_id' => $sibling, 'project_id' => $lop->project_id, 'quantity_plan' => 3,
        ], 'id_boq');
        $route = route('admin.data-boq.destroy', $lop->getKey());

        $this->actingAs($outsider)->delete($route)->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.data-boq.destroy', [$lop->getKey(), $siblingItem]))
            ->assertNotFound();
        DB::table('evidences')->insert([
            'project_id' => $lop->project_id, 'lop_id' => $lop->getKey(), 'boq_item_id' => $item->id_boq,
            'file_path' => 'evidences/target.jpg',
        ]);
        Storage::disk('public')->put('evidences/target.jpg', 'photo');
        $this->delete(route('admin.data-ihld.destroy', ['pt3', $lop->getKey()]))->assertSessionHas('master_delete_error');
        $this->delete($route)->assertSessionHas('master_delete_error');
        $this->assertDatabaseHas('boq_items', ['id_boq' => $item->id_boq]);
        Storage::disk('public')->assertExists('evidences/target.jpg');

        $lop->update(['status_progress' => 'golive', 'sdi_approval_status' => 'approved', 'is_golive' => true, 'golive_at' => now()]);
        $this->actingAs($this->account('admin'))->delete($route)->assertForbidden();
        $this->delete(route('projects.boq.destroy', $item->id_boq))->assertForbidden();
        $this->actingAs($this->account('superadmin'))->delete($route)->assertSessionHas('master_delete_success');
        $this->assertDatabaseMissing('boq_items', ['id_boq' => $item->id_boq]);
        $this->assertDatabaseMissing('evidences', ['boq_item_id' => $item->id_boq]);
        Storage::disk('public')->assertMissing('evidences/target.jpg');
        $this->assertDatabaseHas('boq_items', ['id_boq' => $siblingItem]);
        $this->assertSame('inisiasi', $lop->fresh()->status_progress);
        $this->assertFalse((bool) $lop->fresh()->is_golive);
        $this->assertNull($lop->fresh()->golive_at);
        $this->assertSame('draft', $preparation->fresh()->review_status);
        $this->assertEquals($started, $preparation->fresh()->go_deploy_started_at);
        $this->assertDatabaseHas('lop_stage_histories', ['lop_id' => $lop->getKey(), 'stage_code' => 'go_deploy']);

        $this->uploadBoq($admin, $lop->id_ihld, 12);
        $this->assertSame('go_deploy', $lop->fresh()->status_progress);
        $preparation->update(['review_status' => 'assigned', 'mitra_id' => $this->account('waspang')->getKey()]);
        $this->actingAs($admin)->delete($route)->assertSessionHas('master_delete_success');
        $this->assertNull($preparation->fresh()->mitra_id);
    }

    public function test_superadmin_can_delete_one_boq_item_and_its_evidence(): void
    {
        DB::statement('ALTER TABLE evidences ADD COLUMN boq_item_id INTEGER');
        $admin = $this->account('admin_tif');
        $lop = $this->importIhld($admin, "DELETE-ITEM,LOP Terpilih,KUPANG\n")->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $target = DB::table('boq_items')->where('lop_id', $lop->getKey())->value('id_boq');
        $otherItem = DB::table('boq_items')->insertGetId([
            'lop_id' => $lop->getKey(), 'project_id' => $lop->project_id, 'quantity_plan' => 3,
        ], 'id_boq');
        foreach ([$target, $otherItem] as $itemId) {
            DB::table('evidences')->insert([
                'lop_id' => $lop->getKey(), 'project_id' => $lop->project_id, 'boq_item_id' => $itemId,
                'file_path' => "evidences/item-{$itemId}.jpg",
            ]);
            Storage::disk('public')->put("evidences/item-{$itemId}.jpg", 'photo');
        }

        $this->actingAs($this->account('superadmin'))->delete(route('admin.data-boq.destroy', [$lop->getKey(), $target]))
            ->assertSessionHas('master_delete_success');
        $this->assertDatabaseMissing('boq_items', ['id_boq' => $target]);
        $this->assertDatabaseHas('boq_items', ['id_boq' => $otherItem]);
        $this->assertDatabaseMissing('evidences', ['boq_item_id' => $target]);
        $this->assertDatabaseHas('evidences', ['boq_item_id' => $otherItem]);
        Storage::disk('public')->assertMissing("evidences/item-{$target}.jpg");
        Storage::disk('public')->assertExists("evidences/item-{$otherItem}.jpg");
    }

    public function test_superadmin_can_delete_a_pt3_ihld_with_evidence_and_keep_sibling_data(): void
    {
        DB::statement('ALTER TABLE evidences ADD COLUMN boq_item_id INTEGER');
        (require database_path('migrations/2026_12_13_110000_create_lop_closings_table.php'))->up();
        (require database_path('migrations/2026_12_17_120000_create_push_notification_tables.php'))->up();
        $admin = $this->account('admin_tif');
        $preparation = $this->importIhld($admin, "DELETE-WORK,LOP Terpilih,KUPANG\n");
        $lop = $preparation->lop;
        $this->uploadBoq($admin, $lop->id_ihld, 10);
        $itemId = DB::table('boq_items')->where('lop_id', $lop->getKey())->value('id_boq');
        $sibling = DB::table('lops')->insertGetId(['project_id' => $lop->project_id, 'id_ihld' => 'KEEP-WORK'], 'id_lop');
        DB::table('evidences')->insert([
            ['project_id' => $lop->project_id, 'lop_id' => null, 'boq_item_id' => $itemId, 'file_path' => 'evidences/linked.jpg'],
            ['project_id' => $lop->project_id, 'lop_id' => $sibling, 'boq_item_id' => null, 'file_path' => 'evidences/sibling.jpg'],
            ['project_id' => $lop->project_id, 'lop_id' => null, 'boq_item_id' => null, 'file_path' => 'evidences/unattributed.jpg'],
        ]);
        DB::table('lop_closings')->insert(['lop_id' => $lop->getKey(), 'request_path' => 'closing/pt3/target.pdf']);
        Storage::disk('local')->put('closing/pt3/target.pdf', 'attachment');
        foreach (['linked', 'sibling', 'unattributed'] as $photo) {
            Storage::disk('public')->put("evidences/{$photo}.jpg", 'photo');
        }
        $eventId = DB::table('telegram_webhook_events')->insertGetId([
            'project_id' => $lop->project_id, 'lop_id' => $lop->getKey(),
            'event_type' => 'stage_review_requested', 'payload' => json_encode(['flow' => 'PT3']),
        ], 'id_tele_webhook');
        $messages = [];
        foreach ([['pt3', $lop->getKey(), null], ['pt3', $sibling, null], ['pt2', $lop->getKey(), null],
            [null, null, json_encode(['webhook_event_id' => $eventId])]] as [$type, $lopId, $payload]) {
            $messageId = DB::table('push_messages')->insertGetId([
                'user_id' => $admin->getKey(), 'category' => 'task', 'event_type' => 'stage_review_requested',
                'title' => 'Review', 'body' => 'Review eviden', 'lop_type' => $type, 'lop_id' => $lopId, 'payload' => $payload,
            ]);
            DB::table('push_deliveries')->insert([
                'push_message_id' => $messageId, 'push_device_id' => 1, 'status' => 'sent', 'attempted_at' => now(),
            ]);
            $messages[] = $messageId;
        }

        $this->actingAs($this->account('superadmin'))->delete(route('admin.data-ihld.destroy', ['pt3', $lop->getKey()]))
            ->assertSessionHas('master_delete_success');

        $this->assertDatabaseMissing('lops', ['id_lop' => $lop->getKey()]);
        $this->assertDatabaseMissing('pt3_preparations', ['lop_id' => $lop->getKey()]);
        $this->assertDatabaseMissing('lop_closings', ['lop_id' => $lop->getKey()]);
        $this->assertDatabaseMissing('boq_items', ['id_boq' => $itemId]);
        $this->assertDatabaseHas('lops', ['id_lop' => $sibling]);
        $this->assertDatabaseCount('evidences', 2);
        foreach ([$messages[0], $messages[3]] as $deleted) {
            $this->assertDatabaseMissing('push_messages', ['id' => $deleted]);
            $this->assertDatabaseMissing('push_deliveries', ['push_message_id' => $deleted]);
        }
        foreach ([$messages[1], $messages[2]] as $preserved) {
            $this->assertDatabaseHas('push_messages', ['id' => $preserved]);
            $this->assertDatabaseHas('push_deliveries', ['push_message_id' => $preserved]);
        }
        Storage::disk('local')->assertMissing('closing/pt3/target.pdf');
        Storage::disk('public')->assertMissing('evidences/linked.jpg');
        Storage::disk('public')->assertExists(['evidences/sibling.jpg', 'evidences/unattributed.jpg']);
    }

    private function importIhld(User $account, string $rows): Pt3Preparation
    {
        $path = 'imports/'.uniqid().'.csv';
        Storage::disk('local')->put($path, "id_ihld,nama_lop,branch\n".$rows);
        $import = ImportProcess::create([
            'uuid' => uniqid(), 'import_type' => 'pid', 'project_type' => 'internal', 'customer_id' => 1,
            'original_file_name' => basename($path), 'stored_file_path' => $path, 'disk' => 'local', 'status' => 'queued',
            'uploaded_by' => $account->getKey(), 'summary' => ['options' => ['identity' => 'ihld']],
        ]);
        app(PidImportService::class)->process($import);
        $this->assertSame('completed', $import->fresh()->status, $import->fresh()->error_message ?? '');
        $this->assertSame('ihld', data_get($import->fresh()->summary, 'options.identity'));

        return Pt3Preparation::with('lop')->firstOrFail();
    }

    private function importWorkbook(User $account, string $category, array $rows): ImportProcess
    {
        $path = 'imports/'.uniqid().'.xlsx';
        $disk = Storage::disk('local');
        $disk->makeDirectory('imports');
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->fromArray([
            [...array_keys(IhldWorkbook::HEADERS), 'status_progress', 'pid_sap'],
            ...$rows,
        ], null, 'A1', true);
        (new Xlsx($workbook))->save($disk->path($path));
        $workbook->disconnectWorksheets();
        $import = ImportProcess::create([
            'uuid' => uniqid(), 'import_type' => 'pid', 'project_type' => $category, 'customer_id' => 1,
            'original_file_name' => basename($path), 'stored_file_path' => $path, 'disk' => 'local', 'status' => 'queued',
            'uploaded_by' => $account->getKey(), 'summary' => ['options' => ['identity' => 'ihld']],
        ]);
        app(PidImportService::class)->process($import);
        $this->assertSame('completed', $import->fresh()->status, $import->fresh()->error_message ?? '');

        return $import->fresh();
    }

    public function test_multiple_branch_scopes_control_dashboard_inboxes_and_direct_access(): void
    {
        (require database_path('migrations/2026_12_10_140000_create_area_region_branch_masters.php'))->up();
        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->up();
        (require database_path('migrations/2026_12_12_120000_add_location_scope_to_users.php'))->up();
        $reviewer = $this->account('waspang_tif');
        $pm = $this->account('pm');
        foreach ([$reviewer, $pm] as $user) {
            $user->update(['area_id' => 1, 'location_scope' => ['region_ids' => [2, 3], 'branch_ids' => [12, 15]]]);
        }

        foreach ([
            ['BALNUS', 'KUPANG', 3, 'cakupan-kupang'],
            ['JATENG DIY', 'SURAKARTA', 3, 'cakupan-solo'],
            ['BALNUS', 'FLORES', 3, 'luar-flores'],
            ['JABAR', 'KUPANG', 4, 'luar-area'],
        ] as $index => [$region, $branch, $area, $name]) {
            $id = $index + 1;
            $location = \App\Models\IhldLocation::unguarded(fn () => \App\Models\IhldLocation::firstOrCreate(
                ['area_id' => $area, 'region' => $region, 'branch' => $branch],
            )->id);
            DB::table('projects')->insert(['id_project' => $id, 'program' => 'OSP', 'project_name' => $name]);
            DB::table('pt2_projects')->insert(['id_pt2_project' => $id, 'project_name' => $name, 'program' => 'PT 2']);
            DB::table('lops')->insert(['id_lop' => $id, 'project_id' => $id, 'lop_name' => $name, 'branch' => $branch]);
            DB::table('pt2_lops')->insert(['id_pt2_lop' => $id, 'pt2_project_id' => $id, 'lop_name' => $name, 'branch' => $branch]);
            DB::table('lop_ihld_metadata')->insert([
                ['lop_id' => $id, 'pt2_lop_id' => null, 'ihld_location_id' => $location],
                ['lop_id' => null, 'pt2_lop_id' => $id, 'ihld_location_id' => $location],
            ]);
            Pt3Preparation::create([
                'lop_id' => $id, 'project_id' => $id, 'ihld_key' => $name, 'district' => $branch,
                'review_status' => 'pending', 'prepared_by' => $reviewer->getKey(),
            ]);
        }

        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()
            ->assertSee('cakupan-kupang')->assertSee('cakupan-solo')->assertDontSee('luar-flores')->assertDontSee('luar-area');
        $this->get(route('pt3.preparation.index', ['category' => 'pt2']))->assertOk()
            ->assertSee('cakupan-kupang')->assertSee('cakupan-solo')->assertDontSee('luar-flores')->assertDontSee('luar-area');
        $this->getJson(route('dashboard', ['region' => 'BALNUS']))->assertOk()->assertJsonPath('count', 2);
        $this->get(route('pt3.preparation.show', 3))->assertNotFound();
        $this->post(route('waspang-tif.pt2.assign', 4), ['mitra_id' => $reviewer->getKey()])->assertNotFound();
        $this->actingAs($pm)->get(route('pt2.timeline', 4))->assertNotFound();
        $this->get(route('lops.s-curve', 3))->assertNotFound();
    }

    private function account(string $role, ?string $district = null): User
    {
        $area = DB::getSchemaBuilder()->hasColumn('users', 'region_id') ? 1 : 3;

        return User::create([
            'name' => $role, 'username' => uniqid($role), 'role' => $role,
            'branch' => $district, 'status' => 'active',
        ] + ($role === 'admin_tif' ? ['area_id' => $area] : []))->refresh();
    }

}
