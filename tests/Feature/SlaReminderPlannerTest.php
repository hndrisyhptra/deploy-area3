<?php

namespace Tests\Feature;

use App\Models\PushMessage;
use App\Services\Push\SlaReminderPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SlaReminderPlannerTest extends TestCase
{
    private function lop(array $overrides = []): array
    {
        return array_merge([
            'key' => 'pt3:1', 'type' => 'pt3', 'id' => 1, 'project_id' => 10, 'name' => 'LOP Uji', 'ihld' => 'IHLD-1',
            'status' => 'material_delivery', 'stage' => 'mos', 'class' => 'pt3_jawa', 'region' => 'JATIM', 'branch' => 'SURABAYA',
            'start' => CarbonImmutable::parse('2026-12-01'), 'field_user_id' => 7, 'assigned_by' => 8, 'prepared_by' => 9,
            'age' => 0, 'idle' => 0, 'stage_entered' => null,
        ], $overrides);
    }

    private function plan(array $lop): array
    {
        return app(SlaReminderPlanner::class)->plan($lop, CarbonImmutable::parse('2026-12-01')->addDays($lop['age']));
    }

    public function test_stage_alerts_at_h_minus_3_h_minus_1_and_h(): void
    {
        // MoS PT3 Jawa tanpa histori: awal rencana H+3, durasi 5 hari → tenggat H+8 (slide 11).
        $this->assertSame('H-3 · tenggat MoS', $this->plan($this->lop(['age' => 5]))[0]['title']);
        $this->assertSame('H-1 · tenggat MoS', $this->plan($this->lop(['age' => 7]))[0]['title']);
        $this->assertSame('Hari ini tenggat MoS', $this->plan($this->lop(['age' => 8]))[0]['title']);
        $this->assertSame([], $this->plan($this->lop(['age' => 6])));
        $this->assertStringContainsString('harus selesai 09 Dec 2026 (batas 5 hari sejak masuk 04 Dec)', $this->plan($this->lop(['age' => 8]))[0]['body']);
    }

    public function test_stage_timer_starts_when_lop_enters_the_stage(): void
    {
        // Inisiasi selesai dalam 1 hari: MoS masuk 02 Des → tenggat 07 Des (5 hari), bukan H+8.
        $mos = fn (int $age) => $this->plan($this->lop(['age' => $age, 'stage_entered' => CarbonImmutable::parse('2026-12-02 15:30')]));
        $this->assertSame('H-1 · tenggat MoS', $mos(5)[0]['title']);
        $this->assertSame('Hari ini tenggat MoS', $mos(6)[0]['title']);
        $this->assertSame('TERLAMBAT 1 hari · MoS', $mos(7)[0]['title']);
        $this->assertSame(['2026-12-02', '2026-12-07'], [$mos(6)[0]['stage_entered'], $mos(6)[0]['stage_due']]);

        // Instalasi masuk H+10 (MoS lambat): timer Instalasi tetap 20 hari penuh dari H+10.
        $instalasi = $this->plan($this->lop(['stage' => 'instalasi', 'age' => 27, 'stage_entered' => CarbonImmutable::parse('2026-12-11')]));
        $this->assertSame('H-3 · tenggat Instalasi', $instalasi[0]['title']);

        // Masuk tahap tidak dihitung sebelum Go Deploy.
        $early = $this->plan($this->lop(['stage' => 'inisiasi', 'age' => 3, 'stage_entered' => CarbonImmutable::parse('2026-11-20')]));
        $this->assertSame('Hari ini tenggat Inisiasi', $early[0]['title']);
    }

    public function test_overdue_alert_repeats_daily_and_escalates_to_l2_after_three_days(): void
    {
        $late1 = $this->plan($this->lop(['age' => 9]));
        $this->assertSame(['sla_stage_overdue'], array_column($late1, 'event_type'));
        $this->assertSame('TERLAMBAT 1 hari · MoS', $late1[0]['title']);
        $this->assertTrue($late1[0]['urgent']);
        $this->assertStringContainsString('SUDAH TELAT 1 hari', $late1[0]['body']);
        $this->assertStringContainsString('Kronologi', $late1[0]['body']);
        $this->assertNotSame($late1[0]['dedupe'], $this->plan($this->lop(['age' => 10]))[0]['dedupe']);

        $late3 = $this->plan($this->lop(['age' => 11]));
        $this->assertContains('escalation_l2_overdue', array_column($late3, 'event_type'));
    }

    public function test_idle_lop_escalates_to_l2(): void
    {
        $items = $this->plan($this->lop(['age' => 4, 'idle' => 3]));
        $this->assertSame(['escalation_l2_idle'], array_column($items, 'event_type'));
        $this->assertSame('L2', $items[0]['level']);
    }

    public function test_l3_at_60_percent_before_finishing_and_l4_ladder(): void
    {
        // Stage 1 Jawa 35 hari: L3 mulai H+21 bila belum Finishing.
        $instalasi = $this->lop(['stage' => 'instalasi', 'age' => 21]);
        $this->assertContains('escalation_l3_stage1_60', array_column($this->plan($instalasi), 'event_type'));
        $this->assertNotContains('escalation_l3_stage1_60', array_column($this->plan($this->lop(['stage' => 'finish_install', 'age' => 21])), 'event_type'));

        // L4: 80% (H+28) → lewat Stage 1 (H+36) → lewat Stage 2 (H+56); hanya yang terberat.
        $l4 = fn (int $age) => array_values(array_filter(array_column($this->plan($this->lop(['stage' => 'golive', 'age' => $age])), 'event_type'), fn ($e) => str_starts_with($e, 'escalation_l4')));
        $this->assertSame([], $l4(27));
        $this->assertSame(['escalation_l4_stage1_80'], $l4(28));
        $this->assertSame(['escalation_l4_stage1'], $l4(36));
        $this->assertSame(['escalation_l4_stage2'], $l4(56));
    }

    public function test_non_java_and_pt2_budgets(): void
    {
        // PT3 Non-Jawa MoS tanpa histori: awal H+5 + 7 hari = H+12.
        $this->assertSame('Hari ini tenggat MoS', $this->plan($this->lop(['class' => 'pt3_non_jawa', 'age' => 12]))[0]['title']);
        // PT2 Instalasi tanpa histori: awal H+1 + 2 hari = H+3; Stage 1 = 6 hari → L4 80% pada H+5.
        $pt2 = $this->lop(['key' => 'pt2:4', 'type' => 'pt2', 'class' => 'pt2', 'stage' => 'instalasi', 'age' => 3]);
        $this->assertSame('Hari ini tenggat Instalasi', $this->plan($pt2)[0]['title']);
        $this->assertContains('escalation_l4_stage1_80', array_column($this->plan(array_merge($pt2, ['stage' => 'golive', 'age' => 5])), 'event_type'));
    }

    public function test_run_targets_assignees_scoped_levels_and_is_idempotent(): void
    {
        config(['push.enabled' => false]);
        DB::unprepared(<<<'SQL'
            CREATE TABLE roles (id_roles INTEGER PRIMARY KEY, code TEXT UNIQUE, name TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO roles (id_roles, code) VALUES (1, 'waspang'), (2, 'waspang_tif'), (3, 'tif'), (4, 'super_tif'), (5, 'admin_tif'), (6, 'sdi');
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, name TEXT, username TEXT, role_id INTEGER, status TEXT,
                area_id INTEGER, region_id INTEGER, branch_id INTEGER, region TEXT, branch TEXT, location_scope TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO users (id_user, name, username, role_id, status) VALUES
                (7, 'Mitra', 'mitra', 1, 'active'), (8, 'Waspang TIF penugas', 'wtif', 2, 'active'),
                (20, 'TIF Region', 'tif', 3, 'active'), (30, 'Super TIF', 'stif', 4, 'active');
            CREATE TABLE notifications (id_notification INTEGER PRIMARY KEY, user_id INTEGER, project_id INTEGER, type TEXT, title TEXT,
                message TEXT, redirect_url TEXT, is_read BOOL DEFAULT 0, read_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE lops (id_lop INTEGER PRIMARY KEY, project_id INTEGER, lop_name TEXT, id_ihld TEXT, branch TEXT, status_progress TEXT,
                status_progress_before_hold TEXT, is_golive BOOL DEFAULT 0, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt3_preparations (id INTEGER PRIMARY KEY, lop_id INTEGER, project_id INTEGER, district TEXT, mitra_id INTEGER,
                assigned_by INTEGER, prepared_by INTEGER, go_deploy_started_at TEXT);
            CREATE TABLE ihld_locations (id INTEGER PRIMARY KEY, area_id INTEGER, region TEXT, branch TEXT);
            CREATE TABLE lop_stage_histories (id INTEGER PRIMARY KEY, lop_id INTEGER, stage_code TEXT, entered_at TEXT, completed_at TEXT);
            INSERT INTO lop_stage_histories (lop_id, stage_code, entered_at) VALUES
                (1, 'inisiasi', '2026-11-25 08:00:00'), (1, 'go_deploy', '2026-12-01 09:00:00'),
                (1, 'material_delivery', '2026-12-04 10:00:00'), (1, 'hold', '2026-12-05 10:00:00'),
                (1, 'persiapan_instalasi', '2026-12-06 10:00:00'),
                (2, 'go_deploy', '2026-12-01 09:00:00'), (2, 'instalasi', '2026-12-02 09:00:00');
            CREATE TABLE lop_ihld_metadata (id INTEGER PRIMARY KEY, lop_id INTEGER, pt2_lop_id INTEGER, ihld_location_id INTEGER);
            CREATE TABLE pt2_projects (id_pt2_project INTEGER PRIMARY KEY, branch TEXT, program TEXT);
            CREATE TABLE pt2_lops (id_pt2_lop INTEGER PRIMARY KEY, pt2_project_id INTEGER, lop_name TEXT, id_ihld TEXT, branch TEXT,
                status_progress TEXT, is_golive BOOL DEFAULT 0, sdi_approval_status TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE pt2_assignments (id_pt2_assignment INTEGER PRIMARY KEY, pt2_lop_id INTEGER, pt2_project_id INTEGER,
                teknisi_id INTEGER, assigned_by INTEGER, created_at TEXT, updated_at TEXT);
            INSERT INTO ihld_locations VALUES (1, 3, 'JATIM', 'SURABAYA'), (2, 3, 'BALNUS', 'DENPASAR');
            INSERT INTO lops VALUES
                (1, 10, 'LOP Surabaya', 'IHLD-1', 'SURABAYA', 'material_delivery', NULL, 0, NULL, NULL),
                (2, 11, 'LOP Denpasar', 'IHLD-2', 'DENPASAR', 'instalasi', NULL, 0, NULL, NULL),
                (3, 12, 'LOP Carry Over', 'IHLD-3', 'SURABAYA', 'instalasi', NULL, 0, NULL, NULL);
            INSERT INTO lop_ihld_metadata VALUES (1, 1, NULL, 1), (2, 2, NULL, 2), (3, 3, NULL, 1);
            INSERT INTO pt3_preparations VALUES
                (1, 1, 10, 'SURABAYA', 7, 8, 8, '2026-12-01 09:00:00'),
                (2, 2, 11, 'DENPASAR', 7, 8, 8, '2026-12-01 09:00:00'),
                (3, 3, 12, 'SURABAYA', 7, 8, 8, '2026-11-20 09:00:00');
        SQL);
        (require database_path('migrations/2026_12_17_120000_create_push_notification_tables.php'))->up();

        // 2026-12-09: LOP 1 (Jawa) masuk MoS 04 Des (Hold tidak me-reset timer) → tenggat 09 Des = "Hari ini";
        // LOP 2 (Non-Jawa) masuk Instalasi 02 Des → tenggat 28 Des, belum ada alert.
        $result = app(SlaReminderPlanner::class)->run(CarbonImmutable::parse('2026-12-09 07:00'));

        $this->assertSame(['pt3:1'], array_values(array_unique(array_column($result['planned'], 'lop'))));
        $this->assertContains('pt3:3: carry over (Go Deploy sebelum 2026-12-01)', $result['skipped']);
        $this->assertEqualsCanonicalizing([7, 8], PushMessage::where('lop_id', 1)->pluck('user_id')->all());
        $this->assertSame(url('/waspang/projects/10'), PushMessage::where('user_id', 7)->value('url'));
        $this->assertSame('Hari ini tenggat MoS', PushMessage::where('user_id', 7)->value('title'));
        $this->assertSame('2026-12-04', PushMessage::where('user_id', 7)->first()->payload['stage_entered_at']);
        $this->assertSame('disabled', PushMessage::value('status'));
        $this->assertSame(0, DB::table('notifications')->count(), 'Notifikasi in-app hanya dibuat saat push aktif.');

        // Dijalankan ulang di hari yang sama: tidak ada pesan ganda.
        app(SlaReminderPlanner::class)->run(CarbonImmutable::parse('2026-12-09 12:00'));
        $this->assertSame(2, PushMessage::count());

        // H+28 (2026-12-29): L4 80% ke role L4 (super_tif, admin_tif) tanpa scope = seluruh area.
        app(SlaReminderPlanner::class)->run(CarbonImmutable::parse('2026-12-29'));
        $this->assertSame([30], PushMessage::where('level', 'L4')->where('lop_id', 1)->pluck('user_id')->all());
        $this->assertTrue(PushMessage::where('level', 'L3')->where('lop_id', 1)->where('user_id', 20)->exists());
    }
}
