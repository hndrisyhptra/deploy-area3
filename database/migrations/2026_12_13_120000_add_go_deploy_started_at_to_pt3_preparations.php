<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pt3_preparations', 'lop_id')
            || ! Schema::hasColumn('lops', 'golive_at')
            || Schema::hasColumn('pt3_preparations', 'go_deploy_started_at')) {
            throw new RuntimeException('Periksa schema Preparation PT3 dan ledger sebelum menambah tanggal mulai Go Deploy.');
        }

        Schema::table('pt3_preparations', function (Blueprint $table): void {
            $table->timestamp('go_deploy_started_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('pt3_preparations')->whereNotNull('go_deploy_started_at')->exists()) {
            throw new RuntimeException('Tanggal SLA Go Deploy sudah tercatat. Cadangkan data sebelum rollback.');
        }

        Schema::table('pt3_preparations', fn (Blueprint $table) => $table->dropColumn('go_deploy_started_at'));
    }
};
