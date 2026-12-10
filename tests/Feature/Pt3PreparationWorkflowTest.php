<?php

namespace Tests\Feature;

use App\Models\ImportProcess;
use App\Models\Pt3Preparation;
use App\Models\User;
use App\Services\Imports\PidImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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
            CREATE TABLE customers (id_customer INTEGER PRIMARY KEY, customer_name TEXT, is_active BOOL DEFAULT 1);
            CREATE TABLE projects (id_project INTEGER PRIMARY KEY, customer_id INTEGER, project_name TEXT,
                pid TEXT, pid_sap TEXT, program TEXT, branch TEXT, sto TEXT, mitra_name TEXT, execution_type TEXT,
                kml_file TEXT, kml_lat REAL, kml_lng REAL, created_at TEXT, updated_at TEXT);
            CREATE TABLE lops (id_lop INTEGER PRIMARY KEY, project_id INTEGER, id_ihld TEXT COLLATE NOCASE, lop_name TEXT,
                program_sap TEXT, branch TEXT, sto TEXT, package_id INTEGER, start_tgl TEXT, mapping_status TEXT,
                status_progress TEXT, is_golive BOOL DEFAULT 0, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_projects (id_pt2_project INTEGER PRIMARY KEY, customer_id INTEGER, project_name TEXT,
                pid TEXT, pid_sap TEXT, program TEXT, branch TEXT, sto TEXT, mitra_name TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_lops (id_pt2_lop INTEGER PRIMARY KEY, pt2_project_id INTEGER,
                id_ihld TEXT COLLATE NOCASE, lop_name TEXT, pid_sap TEXT, branch TEXT, sto TEXT, tematik TEXT,
                batch TEXT, mitra_name TEXT, no_sp TEXT, tgl_sp TEXT, tgl_toc TEXT, status_progress TEXT,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE boq_items (id_boq INTEGER PRIMARY KEY, lop_id INTEGER, project_id INTEGER, quantity_plan INTEGER);
            CREATE TABLE packages (id_package INTEGER PRIMARY KEY, package_name TEXT, package_code TEXT, customer_id INTEGER);
            CREATE TABLE evidences (id_evidence INTEGER PRIMARY KEY, project_id INTEGER, status TEXT);
            CREATE TABLE pro_assign (id_proassign INTEGER PRIMARY KEY, project_id INTEGER, waspang_id INTEGER, assigned_by INTEGER,
                created_at TEXT, updated_at TEXT);
            CREATE TABLE notifications (id_notification INTEGER PRIMARY KEY, user_id INTEGER, project_id INTEGER,
                type TEXT, title TEXT, message TEXT, redirect_url TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE telegram_webhook_events (id_tele_webhook INTEGER PRIMARY KEY, event_type TEXT, recipient_type TEXT,
                recipient_user_id INTEGER, recipient_role TEXT, project_id INTEGER, lop_id INTEGER, title TEXT, message TEXT,
                payload TEXT, status TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE project_stages (id INTEGER PRIMARY KEY, code TEXT UNIQUE, label TEXT, phase_group TEXT,
                sequence INTEGER, color TEXT, is_active BOOL, created_at TEXT, updated_at TEXT);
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
        DB::table('roles')->insert([
            ['code' => 'waspang', 'name' => 'Mitra'],
            ['code' => 'superadmin', 'name' => 'Superadmin'],
        ]);
        DB::table('customers')->insert(['id_customer' => 1]);
        DB::table('packages')->insert(['id_package' => 1, 'package_name' => 'Package PT3', 'package_code' => 'PKG-1', 'customer_id' => 1]);
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();
        $this->withoutVite();
    }

    public function test_drm_requires_documents_and_district_verification_before_mitra_receives_the_lop(): void
    {
        $admin = $this->account('admin_tif');
        $reviewer = $this->account('waspang_tif', 'KUPANG');
        $outside = $this->account('waspang_tif', 'MATARAM');
        $mitra = $this->account('waspang');

        $lop = $this->importIhld($admin, "001-LOP,LOP Kupang,KUPANG\n")->lop;
        $id = $lop->getKey();
        $show = route('pt3.preparation.show', $id);
        $upload = route('pt3.preparation.upload', $id);
        $submit = route('pt3.preparation.submit', $id);
        $review = route('pt3.preparation.review', $id);
        $assign = route('pt3.preparation.assign', $id);

        $this->actingAs($admin)->from($show)->post($upload, $this->document('survey'))
            ->assertRedirect($show)->assertSessionHasErrors('preparation');
        DB::table('lops')->where('id_lop', $id)->update(['package_id' => 1]);
        DB::table('boq_items')->insert(['lop_id' => $id, 'project_id' => $lop->project_id, 'quantity_plan' => 10]);
        $this->actingAs($admin)->get(route('pt3.preparation.index'))->assertOk()->assertSee('LOP Kupang');
        $this->get($show)->assertOk()->assertSee('Package PT3');
        $this->get(route('pt3.preparation.osp'))->assertOk()->assertSee('Upload KML');
        $this->post(route('pt3.preparation.kml', $id), [
            'kml_file' => UploadedFile::fake()->createWithContent('plan.kml',
                '<?xml version="1.0"?><kml><Placemark><Point><coordinates>123.6,-10.1,0</coordinates></Point></Placemark></kml>'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($lop->project()->value('kml_file'));
        $this->post($upload, $this->document('nde_mitra'))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($upload, $this->document('survey'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('inisiasi', $lop->fresh()->status_progress);
        $this->post($upload, $this->document('perizinan'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('drm', $lop->fresh()->status_progress);
        $preparation = Pt3Preparation::where('lop_id', $id)->firstOrFail();
        $drmAt = $preparation->getRawOriginal('drm_at');
        $document = $preparation->documents()->firstOrFail();
        $this->post($review, ['decision' => 'approve'])->assertForbidden();
        $this->post(route('admin.evidences.approve', 1))->assertForbidden();

        $this->actingAs($outside)->get(route('pt3.preparation.index'))->assertOk()->assertDontSee('LOP Kupang');
        $this->get($show)->assertNotFound();
        $this->get(route('pt3.preparation.download', [$id, $document->id]))->assertNotFound();
        $this->post($review, ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($reviewer)->get(route('pt3.preparation.index'))->assertOk()->assertSee('LOP Kupang')->assertSee('3/3');
        $this->get($show)->assertOk()->assertSee('Setujui Go Deploy');
        $this->from($show)->post($assign, ['mitra_id' => $mitra->getKey()])->assertSessionHasErrors('preparation');
        $this->post($review, ['decision' => 'return', 'note' => 'Perbaiki berkas Survey'])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($admin)->from($show)->post($submit)->assertSessionHasErrors('preparation');
        $this->post($upload, $this->document('survey'))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($submit)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($drmAt, $preparation->fresh()->getRawOriginal('drm_at'));
        $this->assertSame(4, $preparation->documents()->count());

        $this->actingAs($reviewer)->post($review, ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('drm', $lop->fresh()->status_progress);
        $this->get(route('pt3.preparation.index', ['status' => 'verified']))->assertOk()->assertSee('LOP Kupang');
        $this->assertDatabaseCount('pro_assign', 0);
        $this->post($assign, ['mitra_id' => $mitra->getKey()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('material_delivery', $lop->fresh()->status_progress);
        $this->assertDatabaseHas('pro_assign', [
            'project_id' => $lop->project_id, 'waspang_id' => $mitra->getKey(), 'assigned_by' => $reviewer->getKey(),
        ]);
        $this->actingAs($mitra)->get(route('waspang.projects.show', $lop->project_id))
            ->assertRedirect(route('waspang.projects.persiapan', $lop->project_id));

        $evidenceId = DB::table('evidences')->insertGetId([
            'project_id' => $lop->project_id, 'lop_id' => $id, 'status' => 'pending',
        ]);
        $this->actingAs($outside)->post(route('admin.evidences.approve', $evidenceId))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.evidences.approve', $evidenceId))->assertForbidden();
        $this->actingAs($reviewer);
        $this->from($show)->post($assign, ['mitra_id' => $mitra->getKey()])->assertSessionHasErrors('preparation');
        $this->assertDatabaseCount('telegram_webhook_events', 1);
    }

    public function test_ihld_import_deduplicates_rows_and_reimport_preserves_identity(): void
    {
        $admin = $this->account('admin_tif');
        $first = $this->importIhld($admin, "IHLD-1,LOP Asli,KUPANG\nihld-1,Duplikat,MATARAM\n");
        $this->importIhld($admin, "ihld-1,Nama Baru,MATARAM\n");

        $this->assertDatabaseCount('lops', 1);
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('pt3_preparations', 1);
        $this->assertDatabaseHas('import_processes_errors', ['error_code' => 'duplicate_data']);
        $this->assertSame('LOP Asli', $first->lop->fresh()->lop_name);
        $this->assertSame('KUPANG', $first->fresh()->district);
    }

    public function test_admin_tif_can_use_shared_import_page_only_for_pt3(): void
    {
        $admin = $this->account('admin_tif');
        $upload = UploadedFile::fake()->createWithContent('ihld.csv', "id_ihld,nama_lop,branch\nIHLD-1,LOP,KUPANG\n");

        $this->actingAs($admin)->get(route('admin.import.pid'))->assertOk()
            ->assertSee('name="project_type" value="internal"', false)
            ->assertDontSee('name="project_type" value="pt2"', false);
        $this->post(route('admin.import.pid.upload'), ['file' => $upload, 'project_type' => 'internal'])->assertRedirect();
        $import = ImportProcess::firstOrFail();
        $this->assertSame('internal', $import->project_type);
        $this->assertSame('ihld', data_get($import->summary, 'options.identity'));
        Queue::assertPushed(\App\Jobs\ProcessPidImportJob::class, fn ($job) => $job->importId === $import->getKey());
        $this->post(route('admin.import.pid.upload'), ['file' => $upload, 'project_type' => 'pt2'])->assertSessionHasErrors('project_type');
        $this->assertDatabaseCount('import_processes', 1);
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
        $this->get(route('pt3.preparation.index'))->assertOk()->assertSee('Master ID IHLD');
        $this->get($importPage)->assertOk()->assertSee('Unduh Template PT3');
        $this->get(route('admin.import.pid', ['project_type' => 'pt2']))->assertOk()->assertSee('Unduh Template PT2');
        $this->get(route('admin.import.pid', ['project_type' => 'pt2_untsel']))->assertOk()->assertSee('Unduh Template PT2 UNTSEL');
        $this->get(route('pt3.preparation.template'))->assertDownload('template-id-ihld-pt3.csv');
        $this->get(route('admin.import.pid.template'))->assertDownload('template-id-ihld-pt2.csv');
        $this->get(route('admin.import.pid.template', ['project_type' => 'pt2_untsel']))->assertDownload('template-id-ihld-pt2-untsel.csv');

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

    private function account(string $role, ?string $district = null): User
    {
        return User::create([
            'name' => $role, 'username' => uniqid($role), 'role' => $role,
            'branch' => $district, 'status' => 'active',
        ]);
    }

    private function document(string $category): array
    {
        return [
            'category' => $category,
            'file' => UploadedFile::fake()->create($category.'.pdf', 4, 'application/pdf'),
        ];
    }
}
