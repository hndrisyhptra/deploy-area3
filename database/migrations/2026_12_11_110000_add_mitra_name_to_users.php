<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'mitra_name')) {
            throw new RuntimeException('Periksa struktur tabel users sebelum menambahkan Nama Mitra.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->string('mitra_name')->nullable());
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('mitra_name')->exists()) {
            throw new RuntimeException('Nama Mitra sudah terisi. Simpan datanya sebelum menghapus kolom.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('mitra_name'));
    }
};
