<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insertOrIgnore([
            'code' => 'admin_mitra',
            'name' => 'Admin Mitra',
            'description' => 'Mengelola dokumen FI-OGP GoLive untuk perusahaan mitra yang sama.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('roles')->where('code', 'admin_mitra')->value('id_roles');
        if ($id === null) {
            return;
        }
        if (DB::table('users')->where('role_id', $id)->exists()) {
            throw new RuntimeException('Role Admin Mitra masih digunakan oleh akun pengguna.');
        }
        DB::table('roles')->where('id_roles', $id)->delete();
    }
};
