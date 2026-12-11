<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'phone_number')) {
            throw new RuntimeException('Struktur tabel users perlu diperiksa sebelum migrasi Nomor HP.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->string('phone_number', 16)->nullable());
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('phone_number')->exists()) {
            throw new RuntimeException('Nomor HP sudah terisi. Simpan data sebelum menghapus kolom.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone_number'));
    }
};
