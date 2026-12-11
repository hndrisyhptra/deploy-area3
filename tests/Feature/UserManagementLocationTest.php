<?php

namespace Tests\Feature;

use App\Models\IhldLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserManagementLocationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::unprepared(<<<'SQL'
            CREATE TABLE roles (id_roles INTEGER PRIMARY KEY, code TEXT UNIQUE, name TEXT);
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, nik TEXT, name TEXT, username TEXT,
                role_id INTEGER, status TEXT, password TEXT, area_id INTEGER, region TEXT, branch TEXT,
                last_activity_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE UNIQUE INDEX users_nik_unique ON users(nik);
            CREATE UNIQUE INDEX users_username_unique ON users(username);
            CREATE TABLE ihld_locations (id INTEGER PRIMARY KEY, area_id INTEGER, region TEXT, branch TEXT,
                UNIQUE (area_id, region, branch));
        SQL);

        DB::table('roles')->insert([
            ['id_roles' => 1, 'code' => 'superadmin', 'name' => 'Superadmin'],
            ['id_roles' => 2, 'code' => 'waspang_tif', 'name' => 'Waspang TIF'],
            ['id_roles' => 3, 'code' => 'officer', 'name' => 'Officer'],
        ]);
        DB::table('ihld_locations')->insert(['area_id' => 3, 'region' => 'JATENG DIY', 'branch' => 'SURAKARTA']);
        DB::table('users')->insert([
            'nik' => '102', 'name' => 'Existing Waspang TIF', 'username' => 'existing',
            'role_id' => 2, 'area_id' => 3, 'region' => 'JATENG-DIY', 'branch' => 'SOLO',
        ]);
        DB::table('users')->insert([
            'nik' => '103', 'name' => 'Legacy Officer', 'username' => 'legacy',
            'role_id' => 3, 'area_id' => 4, 'region' => 'LEGACY', 'branch' => 'OLD BRANCH',
        ]);
        (require database_path('migrations/2026_12_10_140000_create_area_region_branch_masters.php'))->up();
        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->up();

        $this->actingAs(User::create([
            'nik' => '100', 'name' => 'Superadmin', 'username' => 'superadmin', 'role' => 'superadmin',
        ]))->withoutVite();
    }

    public function test_form_loads_the_region_and_branch_hierarchy_from_ihld_master(): void
    {
        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Area 3')
            ->assertSee('name="area_id"', false)
            ->assertSee('name="region_id"', false)
            ->assertSee('name="branch_id"', false)
            ->assertViewHas('locations', fn ($locations) =>
                $locations->get(1)->regions->firstWhere('id_region', 3)->branches->pluck('name')->all()
                === ['DENPASAR', 'FLORES', 'KUPANG', 'MATARAM']
            );
    }

    public function test_waspang_tif_is_saved_in_the_same_district_used_by_the_ihld_inbox(): void
    {
        $this->post(route('admin.users.store'), $this->account() + [
            'area_id' => 1, 'region_id' => 2, 'branch_id' => 12,
        ])->assertSessionHasNoErrors();

        $user = User::where('username', 'new-user')->firstOrFail();

        $this->assertSame('waspang_tif', $user->role);
        $this->assertSame('3', $user->area->code);
        $this->assertSame('JATENGDIY', $user->regionMaster->code);
        $this->assertSame('R426', $user->branchMaster->kode_branch);
        $this->assertSame('SURAKARTA', IhldLocation::forUser($user)->sole()->branch);
    }

    public function test_invalid_branch_and_incomplete_waspang_district_are_rejected(): void
    {
        $this->post(route('admin.users.store'), $this->account() + [
            'area_id' => 1, 'region_id' => 3, 'branch_id' => 7,
        ])->assertSessionHasErrors('branch_id');

        $this->post(route('admin.users.store'), $this->account() + [
            'area_id' => 1, 'region_id' => 3,
        ])->assertSessionHasErrors('branch_id');

        $this->assertDatabaseMissing('users', ['username' => 'new-user']);
    }

    public function test_edit_preserves_legacy_scope_until_an_optional_location_is_changed(): void
    {
        $user = User::where('username', 'legacy')->firstOrFail();
        $this->assertNull($user->area_id);
        $this->assertSame(4, $user->legacy_area_code);
        $update = array_replace($this->account(), ['role' => 'officer', 'password' => null]);
        $route = route('admin.users.update', $user);

        $this->put($route, $update + ['area_id' => 'legacy'])->assertSessionHasNoErrors();
        $this->assertSame('OLD BRANCH', $user->fresh()->branch);

        $this->put($route, $update + ['area_id' => 1, 'region_id' => 3])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', [
            'id_user' => $user->id_user, 'area_id' => 1, 'region_id' => 3, 'branch_id' => null,
        ]);
    }

    public function test_migration_maps_the_legacy_codes_and_can_restore_them(): void
    {
        $user = User::where('username', 'existing')->sole();
        $this->assertSame(1, $user->area_id);
        $this->assertSame(2, $user->region_id);
        $this->assertSame(12, $user->branch_id);
        $this->assertSame('SURAKARTA', IhldLocation::forUser($user)->sole()->branch);

        (require database_path('migrations/2026_12_10_150000_link_users_to_area_region_branch.php'))->down();

        $this->assertDatabaseHas('users', ['username' => 'existing', 'area_id' => 3, 'branch' => 'SOLO']);
        $this->assertDatabaseHas('users', ['username' => 'legacy', 'area_id' => 4, 'branch' => 'OLD BRANCH']);
    }

    private function account(): array
    {
        return ['nik' => '101', 'name' => 'New User', 'username' => 'new-user',
            'role' => 'waspang_tif', 'password' => 'test-password'];
    }
}
