<?php

namespace Tests\Feature;

use App\Models\IhldLocation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserManagementLocationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::unprepared(<<<'SQL'
            CREATE TABLE roles (id_roles INTEGER PRIMARY KEY, code TEXT UNIQUE, name TEXT,
                description TEXT, created_at TEXT, updated_at TEXT);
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
            ['id_roles' => 4, 'code' => 'admin_tif', 'name' => 'Admin TIF'],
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
        (require database_path('migrations/2026_12_11_100000_add_phone_number_to_users.php'))->up();
        (require database_path('migrations/2026_12_11_110000_add_mitra_name_to_users.php'))->up();
        (require database_path('migrations/2026_12_12_120000_add_location_scope_to_users.php'))->up();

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
            ->assertSee('region_ids[]', false)
            ->assertSee('branch_ids[]', false)
            ->assertViewHas('locations', fn ($locations) =>
                $locations->get(1)->regions->firstWhere('id_region', 3)->branches->pluck('name')->all()
                === ['DENPASAR', 'FLORES', 'KUPANG', 'MATARAM']
            );
    }

    public function test_superadmin_can_save_and_replace_multi_location_scopes_for_each_role(): void
    {
        DB::table('ihld_locations')->insert([
            ['area_id' => 3, 'region' => 'BALNUS', 'branch' => 'KUPANG'],
            ['area_id' => 3, 'region' => 'BALNUS', 'branch' => 'FLORES'],
            ['area_id' => 4, 'region' => 'JABAR', 'branch' => 'KUPANG'],
        ]);
        foreach (['waspang_tif', 'admin_tif', 'officer', 'superadmin'] as $index => $role) {
            $data = array_replace($this->account(), [
                'role' => $role, 'username' => 'scoped-'.$role, 'nik' => 200 + $index,
                'area_id' => 1, 'region_ids' => [2, 3], 'branch_ids' => [12, 15],
            ]);
            $data['nik'] = (string) $data['nik'];
            $this->post(route('admin.users.store'), $data)->assertSessionHasNoErrors();
            $user = User::where('username', $data['username'])->sole();
            $this->assertSame(['region_ids' => [2, 3], 'branch_ids' => [12, 15]], $user->location_scope);
            $this->assertSame(['KUPANG', 'SURAKARTA'], IhldLocation::forUser($user)->orderBy('branch')->pluck('branch')->all());

            $update = array_replace($data, ['edit_location_scope' => '1', 'region_ids' => [3], 'branch_ids' => []]);
            $this->put(route('admin.users.update', $user), $update)->assertSessionHasNoErrors();
            $this->assertSame(['FLORES', 'KUPANG'], IhldLocation::forUser($user->fresh())->orderBy('branch')->pluck('branch')->all());

            $this->put(route('admin.users.update', $user), array_replace($update, ['branch_ids' => [12]]))
                ->assertSessionHasErrors('branch_ids');
            $this->assertSame(['region_ids' => [3], 'branch_ids' => []], $user->fresh()->location_scope);
        }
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

    public function test_admin_tif_requires_an_area_and_can_save_and_edit_a_phone_number(): void
    {
        $data = array_replace($this->account(), ['role' => 'admin_tif', 'phone_number' => '0812 3456-7890']);
        $url = route('admin.users.store');

        $this->post($url, $data)->assertSessionHasErrors('area_id');
        $this->post($url, $data + ['area_id' => 1, 'region_id' => 3, 'branch_id' => 15])
            ->assertSessionHasErrors(['region_id', 'branch_id']);
        $this->post($url, array_replace($data, ['area_id' => 1, 'phone_number' => 'invalid-phone']))
            ->assertSessionHasErrors('phone_number');
        $this->post($url, $data + ['area_id' => 1])->assertSessionHasNoErrors();

        $user = User::where('username', 'new-user')->sole();
        $this->assertSame(3, $user->ihldAreaCode());
        $this->assertNull($user->region_id);
        $this->assertNull($user->branch_id);
        $this->assertSame('081234567890', $user->phone_number);
        $this->assertArrayNotHasKey('phone_number', $user->toArray());
        $this->get(route('admin.users.index', ['search' => '081234567890']))->assertOk()
            ->assertSee('Nomor HP')->assertSee('081234567890');

        $this->put(route('admin.users.update', $user), array_replace($data, [
            'area_id' => 1, 'phone_number' => '+62 (812) 3456-7890', 'password' => null,
        ]))->assertSessionHasNoErrors();
        $this->assertSame('+6281234567890', $user->fresh()->phone_number);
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

    public function test_superadmin_can_manage_the_role_catalog_from_user_management(): void
    {
        $index = route('admin.users.roles.index');
        $store = route('admin.users.roles.store');
        $this->get(route('admin.users.index'))->assertOk()->assertSee($index)->assertSee('Role Akses');
        $this->get($index)->assertOk()->assertSee('Tambah Role')->assertSee('Role sistem')
            ->assertSee('aria-label="Edit role Superadmin"', false);

        $data = ['code' => 'area_reports', 'name' => 'Laporan Area', 'description' => 'Role untuk pelaporan Area.'];
        $this->from($index)->post($store, $data)->assertRedirect($index)->assertSessionHasNoErrors();
        $role = Role::where('code', 'area_reports')->sole();
        $this->from($index)->post($store, array_replace($data, ['code' => 'AREA_REPORTS']))->assertSessionHasErrors('code');
        $this->get(route('admin.users.roles.index', ['search' => 'Laporan Area']))
            ->assertOk()->assertSee('Laporan Area')->assertSee('Belum dikonfigurasi')->assertDontSee('Waspang TIF');
        $this->get(route('admin.users.index'))->assertOk()->assertDontSee('area_reports');
        $this->post(route('admin.users.store'), array_replace($this->account(), ['role' => 'area_reports']))
            ->assertSessionHasErrors('role');

        $this->from($index)->put(route('admin.users.roles.update', $role), [
            'code' => 'area_monitor', 'name' => 'Monitoring Area', 'description' => 'Nama role diperbarui.',
        ])->assertRedirect($index)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roles', ['id_roles' => $role->getKey(), 'code' => 'area_monitor', 'name' => 'Monitoring Area']);
        $this->delete(route('admin.users.roles.destroy', $role))->assertRedirect($index);
        $this->assertModelMissing($role);
    }

    public function test_system_and_in_use_roles_protect_codes_and_deletion(): void
    {
        $index = route('admin.users.roles.index');
        $system = Role::where('code', 'superadmin')->sole();
        $this->from($index)->put(route('admin.users.roles.update', $system), [
            'code' => 'administrator', 'name' => 'Super Admin Area',
        ])->assertSessionHasErrors('code');
        $this->from($index)->put(route('admin.users.roles.update', $system), [
            'name' => 'Super Admin Area',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roles', ['id_roles' => $system->getKey(), 'code' => 'superadmin', 'name' => 'Super Admin Area']);
        $this->delete(route('admin.users.roles.destroy', $system))->assertSessionHas('error');
        $this->assertModelExists($system);

        $used = Role::create(['code' => 'legacy_role', 'name' => 'Role Lama']);
        $user = User::where('username', 'legacy')->sole();
        $user->update(['role_id' => $used->getKey(), 'status' => 'inactive']);
        $this->get(route('admin.users.roles.index', ['search' => 'legacy_role']))->assertOk()
            ->assertSee('Role masih digunakan')->assertDontSee('aria-label="Hapus role Role Lama"', false);
        $this->delete(route('admin.users.roles.destroy', $used))->assertSessionHas('error');
        $this->put(route('admin.users.roles.update', $used), ['code' => 'legacy_renamed', 'name' => 'Nama Baru'])
            ->assertSessionHasErrors('code');
        $this->assertSame($used->getKey(), $user->fresh()->role_id);
        $this->assertModelExists($used);
    }

    public function test_officer_cannot_manage_roles_or_assign_superadmin(): void
    {
        $superadmin = User::where('username', 'superadmin')->sole();
        $officer = User::where('username', 'legacy')->sole();
        $role = Role::where('code', 'officer')->sole();
        $this->actingAs($officer)->get(route('admin.users.index'))->assertOk()->assertDontSee('Role Akses');
        $this->get(route('admin.users.roles.index'))->assertForbidden();
        $this->post(route('admin.users.roles.store'), [])->assertForbidden();
        $this->put(route('admin.users.roles.update', $role), [])->assertForbidden();
        $this->delete(route('admin.users.roles.destroy', $role))->assertForbidden();
        $this->post(route('admin.users.store'), array_replace($this->account(), ['role' => 'superadmin']))->assertForbidden();
        $this->post(route('admin.users.store'), array_replace($this->account(), ['role' => ['superadmin']]))
            ->assertSessionHasErrors('role');
        $this->put(route('admin.users.update', $officer), ['name' => 'Officer', 'role' => 'superadmin'])->assertForbidden();
        $this->put(route('admin.users.update', $superadmin), ['name' => 'Officer', 'role' => 'officer'])->assertForbidden();
        $this->delete(route('admin.users.destroy', $superadmin))->assertForbidden();
    }

    public function test_company_name_is_optional_searchable_and_can_be_cleared(): void
    {
        Role::create(['code' => 'waspang', 'name' => 'Mitra']);
        $data = array_replace($this->account(), ['role' => 'waspang']);
        $this->post(route('admin.users.store'), $data)->assertSessionHasNoErrors();
        $user = User::where('username', 'new-user')->sole();
        $this->assertNull($user->mitra_name);

        $edit = route('admin.users.update', $user);
        $this->put($edit, $data + ['mitra_name' => str_repeat('a', 256)])->assertSessionHasErrors('mitra_name');
        $this->put($edit, $data + ['mitra_name' => ' PT Jaringan Selatan '])->assertSessionHasNoErrors();
        $this->assertSame('PT Jaringan Selatan', $user->fresh()->mitra_name);
        $this->assertArrayNotHasKey('mitra_name', $user->fresh()->toArray());
        $this->put($edit, $data)->assertSessionHasNoErrors();
        $this->get(route('admin.users.index', ['search' => 'Jaringan Selatan']))->assertOk()
            ->assertSee('Nama Mitra')->assertSee('PT Jaringan Selatan')->assertSee('New User');
        $this->put($edit, $data + ['mitra_name' => ''])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->mitra_name);
    }

    private function account(): array
    {
        return ['nik' => '101', 'name' => 'New User', 'username' => 'new-user',
            'role' => 'waspang_tif', 'password' => 'test-password'];
    }
}
