<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pt2_lops', 'id_ihld')) {
            throw new RuntimeException('Kolom pt2_lops.id_ihld diperlukan untuk impor PT2.');
        }
        if (! Schema::hasIndex('pt2_lops', 'pt2_ihld_import_lookup')) {
            Schema::table('pt2_lops', fn (Blueprint $table) => $table->index('id_ihld', 'pt2_ihld_import_lookup'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('pt2_lops', 'pt2_ihld_import_lookup')) {
            Schema::table('pt2_lops', fn (Blueprint $table) => $table->dropIndex('pt2_ihld_import_lookup'));
        }
    }
};
