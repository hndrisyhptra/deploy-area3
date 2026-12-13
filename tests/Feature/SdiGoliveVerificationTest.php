<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SdiGoliveVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::unprepared(<<<'SQL'
            CREATE TABLE roles (id_roles INTEGER PRIMARY KEY, code TEXT, name TEXT);
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, name TEXT, role_id INTEGER, last_activity_at TEXT, updated_at TEXT);
            CREATE TABLE projects (id_project INTEGER PRIMARY KEY, pid TEXT, project_name TEXT);
            CREATE TABLE pt2_projects (id_pt2_project INTEGER PRIMARY KEY, program TEXT, pid TEXT, project_name TEXT);
            CREATE TABLE lops (id_lop INTEGER PRIMARY KEY, project_id INTEGER, lop_name TEXT, branch TEXT, program_sap TEXT,
                status_progress TEXT, is_golive INTEGER DEFAULT 0, golive_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_lops (id_pt2_lop INTEGER PRIMARY KEY, pt2_project_id INTEGER, lop_name TEXT, branch TEXT,
                status_progress TEXT, sdi_approval_status TEXT, is_golive INTEGER DEFAULT 0, golive_evidence_path TEXT, golive_at TEXT, updated_at TEXT);
            CREATE TABLE lop_golive_submissions (id INTEGER PRIMARY KEY, lop_id INTEGER, submission_status TEXT,
                capture_valins_path TEXT, abd_valid4_path TEXT, kml_path TEXT, mancore_path TEXT);
            CREATE TABLE lop_stage_histories (id INTEGER PRIMARY KEY, lop_id INTEGER, stage_code TEXT, entered_at TEXT,
                completed_at TEXT, completed_by INTEGER, note TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE pro_assign (id_proassign INTEGER PRIMARY KEY, project_id INTEGER, waspang_id INTEGER, teknisi_id INTEGER);
            CREATE TABLE pt2_assignments (id_pt2_assignment INTEGER PRIMARY KEY, pt2_lop_id INTEGER, teknisi_id INTEGER);
            CREATE TABLE mancores_pt2 (pt2_lop_id INTEGER);
            CREATE TABLE surveys_pt2 (pt2_lop_id INTEGER, mode TEXT, pm_approval_status TEXT);
            CREATE TABLE pt2_evidences (id_pt2_evidence INTEGER PRIMARY KEY, pt2_lop_id INTEGER, stage TEXT, evidence_type TEXT, status TEXT);
            CREATE TABLE project_activity_logs (id_project_activity INTEGER PRIMARY KEY, project_id INTEGER, lop_id INTEGER,
                user_id INTEGER, target_user_id INTEGER, evidence_id INTEGER, activity_type TEXT, title TEXT, description TEXT,
                stage TEXT, status_before TEXT, status_after TEXT, meta TEXT, created_at TEXT, updated_at TEXT);

            INSERT INTO roles VALUES (1, 'sdi', 'SDI'), (2, 'admin', 'Admin');
            INSERT INTO users VALUES (1, 'SDI', 1, NULL, NULL), (2, 'Admin', 2, NULL, NULL);
            INSERT INTO projects VALUES (1, 'PID-PT3', 'Project PT3');
            INSERT INTO pt2_projects VALUES (1, 'PT 2', 'PID-PT2', 'Project PT2'), (2, 'PT 2 UNTSEL', 'PID-UNTSEL', 'Project UNTSEL');
            INSERT INTO lops (id_lop, project_id, lop_name, branch, program_sap, status_progress) VALUES
                (1, 1, 'LOP PT3', 'KUPANG', 'OSP', 'fi_ogp_golive'), (2, 1, 'LOP lama PT3', 'KUPANG', 'OSP', 'golive');
            INSERT INTO pt2_lops (id_pt2_lop, pt2_project_id, lop_name, branch, status_progress, sdi_approval_status) VALUES
                (1, 1, 'LOP PT2', 'KUPANG', 'fi_ogp_golive', 'pending'), (2, 2, 'LOP UNTSEL', 'KUPANG', 'fi_ogp_golive', 'pending');
            INSERT INTO lop_golive_submissions VALUES (1, 1, 'submitted', 'valins.jpg', 'abd.pdf', 'map.kml', 'mancore.jpg');
            INSERT INTO mancores_pt2 VALUES (1), (2);
            INSERT INTO surveys_pt2 VALUES (1, 'C', 'approved'), (2, 'C', 'approved');
        SQL);
        foreach ([1, 2] as $lop) {
            $photos = [
                'persiapan' => ['base_tray_feeder', 'base_tray_distribusi'],
                'instalasi' => ['material', 'progress_instalasi'],
                'finishing' => array_fill(0, 8, 'redaman_port'),
            ];
            foreach ($photos as $stage => $types) {
                foreach ($types as $type) {
                    DB::table('pt2_evidences')->insert([
                        'pt2_lop_id' => $lop, 'stage' => $stage, 'evidence_type' => $type, 'status' => 'approved',
                    ]);
                }
            }
        }
        (require database_path('migrations/2026_09_08_090800_create_lop_golive_verifications_table.php'))->up();
        DB::table('lop_golive_verifications')->insert(['lop_id' => 2, 'capture_uim_path' => 'history/uim.png']);
        (require database_path('migrations/2026_12_13_100000_add_capture_ihld_to_golive_verification.php'))->up();

        Storage::fake('public');
        $this->actingAs(User::findOrFail(1))->withoutVite();
    }

    public static function approvalRoutes(): array
    {
        return [
            'PT3' => ['sdi.golive.verify', 1, 'capture_uim', 'lops', 'id_lop', 'lop_golive_verifications', 'lop_id', 'capture_uim_path'],
            'PT2' => ['sdi.eksekusi.golive', 1, 'golive_evidence', 'pt2_lops', 'id_pt2_lop', 'pt2_lops', 'id_pt2_lop', 'golive_evidence_path'],
            'PT2 UNTSEL' => ['sdi.eksekusi.golive', 2, 'golive_evidence', 'pt2_lops', 'id_pt2_lop', 'pt2_lops', 'id_pt2_lop', 'golive_evidence_path'],
        ];
    }

    #[DataProvider('approvalRoutes')]
    public function test_new_golive_requires_both_captures_and_locks_them_after_verification(
        string $route, int $id, string $uimField, string $lopTable, string $lopKey,
        string $captureTable, string $captureKey, string $uimColumn,
    ): void {
        $url = route($route, $id);
        $this->post($url, [$uimField => UploadedFile::fake()->image('uim.png')])
            ->assertSessionHasErrors('capture_ihld');
        $this->post($url, ['capture_ihld' => UploadedFile::fake()->image('ihld.png')])
            ->assertSessionHasErrors($uimField);
        $this->post($url, [
            $uimField => UploadedFile::fake()->image('uim.png'),
            'capture_ihld' => UploadedFile::fake()->image('ihld.png')->size(10241),
        ])->assertSessionHasErrors('capture_ihld');
        $this->assertDatabaseHas($lopTable, [$lopKey => $id, 'is_golive' => 0]);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->post($url, [
            $uimField => UploadedFile::fake()->image('uim.png'),
            'capture_ihld' => UploadedFile::fake()->image('ihld.png')->size(10240),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas($lopTable, [$lopKey => $id, 'is_golive' => 1, 'status_progress' => 'golive']);
        $verification = DB::table($captureTable)->where($captureKey, $id)->first();
        Storage::disk('public')->assertExists([$verification->{$uimColumn}, $verification->capture_ihld_path]);

        $history = $lopTable === 'lops' ? route('sdi.golive.show', $id) : route('sdi.index');
        $this->get($history)->assertOk()->assertSee($verification->capture_ihld_path);

        $this->post($url, [
            $uimField => UploadedFile::fake()->image('new-uim.png'),
            'capture_ihld' => UploadedFile::fake()->image('new-ihld.png'),
        ])->assertSessionHasErrors('verification');
        $this->assertDatabaseHas($captureTable, [$captureKey => $id, 'capture_ihld_path' => $verification->capture_ihld_path]);
        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function test_forms_show_capture_ihld_and_legacy_evidence_remains_visible(): void
    {
        foreach (['sdi.golive.index', 'sdi.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('2. Upload Capture IHLD');
        }
        $this->get(route('sdi.golive.show', 1))->assertOk()->assertSee('2. Upload Capture IHLD');
        $this->get(route('sdi.golive.show', 2))->assertOk()->assertSee('history/uim.png')
            ->assertDontSee('2. Upload Capture IHLD');
    }

    public function test_pt2_requires_mancore_and_approved_evidence_when_sent_and_finalized(): void
    {
        DB::table('pt2_lops')->where('id_pt2_lop', 1)->update(['sdi_approval_status' => null]);
        DB::table('pt2_evidences')->where('id_pt2_evidence', 1)->update(['status' => 'rejected']);
        $send = route('admin.pt2.sendToSdi', 1);
        $this->actingAs(User::findOrFail(2))->post($send)->assertSessionHasErrors('verification');
        $this->assertDatabaseHas('pt2_lops', ['id_pt2_lop' => 1, 'sdi_approval_status' => null]);
        DB::table('pt2_evidences')->where('id_pt2_evidence', 1)->update(['status' => 'approved']);
        $this->post($send)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pt2_lops', ['id_pt2_lop' => 1, 'sdi_approval_status' => 'pending']);
        DB::table('mancores_pt2')->where('pt2_lop_id', 1)->delete();
        $this->actingAs(User::findOrFail(1))->post(route('sdi.eksekusi.golive', 1), [
            'golive_evidence' => UploadedFile::fake()->image('uim.png'),
            'capture_ihld' => UploadedFile::fake()->image('ihld.png'),
        ])->assertSessionHasErrors('verification');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_pending_pt3_can_reuse_a_saved_uim_and_other_roles_cannot_finalize(): void
    {
        DB::table('lop_golive_verifications')->insert(['lop_id' => 1, 'capture_uim_path' => 'existing/uim.png']);
        $url = route('sdi.golive.verify', 1);
        $this->actingAs(User::findOrFail(2))->post($url, [
            'capture_ihld' => UploadedFile::fake()->image('ihld.png'),
        ])->assertForbidden();

        $this->actingAs(User::findOrFail(1))->post($url, [
            'capture_ihld' => UploadedFile::fake()->image('ihld.png'),
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('lop_golive_verifications', ['lop_id' => 1, 'capture_uim_path' => 'existing/uim.png']);
        $this->assertDatabaseHas('lops', ['id_lop' => 1, 'status_progress' => 'golive', 'is_golive' => 1]);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_pt3_draft_documents_and_pt2_outside_sdi_queue_cannot_golive(): void
    {
        DB::table('lop_golive_submissions')->where('lop_id', 1)->update(['submission_status' => 'draft']);
        DB::table('pt2_lops')->where('id_pt2_lop', 1)->update(['sdi_approval_status' => null]);

        $this->post(route('sdi.golive.verify', 1), [
            'capture_uim' => UploadedFile::fake()->image('uim.png'),
            'capture_ihld' => UploadedFile::fake()->image('ihld.png'),
        ])->assertSessionHasErrors('verification');
        $this->post(route('sdi.eksekusi.golive', 1), [
            'golive_evidence' => UploadedFile::fake()->image('uim.png'),
            'capture_ihld' => UploadedFile::fake()->image('ihld.png'),
        ])->assertSessionHasErrors('verification');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
