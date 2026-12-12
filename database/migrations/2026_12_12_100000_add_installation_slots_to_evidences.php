<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumns('evidences', ['id_evidence', 'lop_id', 'boq_item_id'])
            || Schema::hasColumn('evidences', 'installation_unit')
            || Schema::hasColumn('evidences', 'installation_phase')) {
            throw new RuntimeException('Skema eviden instalasi tidak sesuai. Periksa kolom dan ledger migrasi.');
        }

        Schema::table('evidences', function (Blueprint $table) {
            $table->unsignedBigInteger('installation_unit')->nullable();
            $table->string('installation_phase', 12)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('evidences')->whereNotNull('installation_unit')->orWhereNotNull('installation_phase')->exists()) {
            throw new RuntimeException('Slot foto Instalasi sudah berisi data. Simpan histori sebelum melakukan rollback.');
        }

        Schema::table('evidences', function (Blueprint $table) {
            $table->dropColumn(['installation_unit', 'installation_phase']);
        });
    }
};
