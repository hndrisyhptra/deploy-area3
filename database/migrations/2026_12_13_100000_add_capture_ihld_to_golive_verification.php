<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lop_golive_verifications', 'capture_uim_path')
            || ! Schema::hasColumn('pt2_lops', 'golive_evidence_path')) {
            throw new RuntimeException('Penyimpanan Capture UIM untuk PT3 dan PT2 harus tersedia terlebih dahulu.');
        }

        if (! Schema::hasColumn('lop_golive_verifications', 'capture_ihld_path')) {
            Schema::table('lop_golive_verifications', fn (Blueprint $table) => $table->string('capture_ihld_path')->nullable());
        }

        if (! Schema::hasColumn('pt2_lops', 'capture_ihld_path')) {
            Schema::table('pt2_lops', fn (Blueprint $table) => $table->string('capture_ihld_path')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['lop_golive_verifications', 'pt2_lops'] as $table) {
            if (\Illuminate\Support\Facades\DB::table($table)->whereNotNull('capture_ihld_path')->exists()) {
                throw new RuntimeException('Capture IHLD sudah tersimpan. Cadangkan data sebelum menghapus kolom ini.');
            }
        }

        Schema::table('pt2_lops', fn (Blueprint $table) => $table->dropColumn('capture_ihld_path'));
        Schema::table('lop_golive_verifications', fn (Blueprint $table) => $table->dropColumn('capture_ihld_path'));
    }
};
