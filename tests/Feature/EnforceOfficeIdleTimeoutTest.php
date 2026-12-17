<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceOfficeIdleTimeout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class EnforceOfficeIdleTimeoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.office_idle_minutes' => 120]);

        DB::unprepared(<<<'SQL'
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, name TEXT, username TEXT, role TEXT, role_id INTEGER,
                status TEXT, remember_token TEXT, last_activity_at TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO users (id_user, name, username, role, status) VALUES (1, 'Admin TIF', 'admin', 'admin_tif', 'active');
            INSERT INTO users (id_user, name, username, role, status) VALUES (2, 'Mitra', 'mitra', 'waspang', 'active');
            INSERT INTO users (id_user, name, username, role, status) VALUES (3, 'Teknisi', 'teknisi', 'teknisi', 'active');
        SQL);

        Route::middleware(['web', 'auth'])->get('/_test/idle', fn () => response()->json(['ok' => true]));
    }

    private function idleFor(int $minutes): array
    {
        return [EnforceOfficeIdleTimeout::SESSION_KEY => now()->subMinutes($minutes)->timestamp];
    }

    public function test_field_roles_are_configured_and_session_survives_app_close(): void
    {
        $this->assertSame(['waspang', 'teknisi'], config('session.field_roles'));
        $this->assertFalse((bool) config('session.expire_on_close'));
    }

    public function test_idle_limit_zero_disables_the_check(): void
    {
        config(['session.office_idle_minutes' => 0]);

        $this->actingAs(User::find(1))->withSession($this->idleFor(10000))
            ->getJson('/_test/idle')
            ->assertOk();
    }

    public function test_office_account_is_logged_out_after_idle_limit(): void
    {
        $this->actingAs(User::find(1))->withSession($this->idleFor(121))
            ->get('/_test/idle')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();
    }

    public function test_office_account_stays_logged_in_when_active(): void
    {
        $this->actingAs(User::find(1))->withSession($this->idleFor(30))
            ->get('/_test/idle')
            ->assertOk()
            ->assertSessionHas(EnforceOfficeIdleTimeout::SESSION_KEY);
    }

    public function test_field_accounts_keep_the_full_session(): void
    {
        foreach ([2, 3] as $id) {
            $this->actingAs(User::find($id))->withSession($this->idleFor(600))
                ->getJson('/_test/idle')
                ->assertOk();
            $this->assertAuthenticated();
        }
    }

    public function test_json_request_from_idle_office_account_gets_401(): void
    {
        $this->actingAs(User::find(1))->withSession($this->idleFor(500))
            ->getJson('/_test/idle')
            ->assertUnauthorized();
    }

    public function test_login_page_checks_remember_me_by_default(): void
    {
        $html = view('auth.login', ['version' => null, 'errors' => new ViewErrorBag])->render();

        $this->assertMatchesRegularExpression('/name="remember"\s+value="1"\s+checked/', $html);
    }
}
