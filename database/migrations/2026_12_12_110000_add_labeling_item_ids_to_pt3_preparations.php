<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::connection()->pretending() && (! Schema::hasColumns('pt3_preparations', ['id', 'lop_id'])
            || Schema::hasColumn('pt3_preparations', 'labeling_item_ids'))) {
            throw new RuntimeException('Periksa skema dan ledger Preparation PT3 sebelum migrasi Pelabelan.');
        }

        Schema::table('pt3_preparations', function (Blueprint $table) {
            $table->json('labeling_item_ids')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('pt3_preparations')->whereNotNull('labeling_item_ids')->exists()) {
            throw new RuntimeException('Pilihan Pelabelan sudah tersimpan. Cadangkan data sebelum menghapus kolom.');
        }

        Schema::table('pt3_preparations', function (Blueprint $table) {
            $table->dropColumn('labeling_item_ids');
        });
    }
};
