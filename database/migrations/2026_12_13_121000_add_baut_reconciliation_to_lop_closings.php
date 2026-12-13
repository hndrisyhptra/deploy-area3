<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lop_closings', 'lact_at')
            || ! Schema::hasColumn('pt2_lops', 'golive_at')
            || Schema::hasColumn('lop_closings', 'rekon_at')
            || Schema::hasColumn('lop_closings', 'rekon_by')
            || Schema::hasColumn('lop_closings', 'rekon_path')) {
            throw new RuntimeException('Periksa schema Closing dan ledger sebelum menambah Rekon BAUT.');
        }

        Schema::table('lop_closings', function (Blueprint $table): void {
            $table->timestamp('rekon_at')->nullable();
            $table->foreignId('rekon_by')->nullable()->constrained('users', 'id_user')->nullOnDelete();
            $table->string('rekon_path')->nullable();
            $table->index(['appointment_at', 'rekon_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('lop_closings')->whereNotNull('rekon_at')->exists()) {
            throw new RuntimeException('Data Rekon BAUT sudah tercatat. Cadangkan data sebelum rollback.');
        }

        Schema::table('lop_closings', function (Blueprint $table): void {
            $table->dropIndex(['appointment_at', 'rekon_at']);
            $table->dropConstrainedForeignId('rekon_by');
            $table->dropColumn(['rekon_at', 'rekon_path']);
        });
    }
};
