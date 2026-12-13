<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumns('users', ['area_id', 'region_id', 'branch_id'])
            || ! Schema::hasTable('regions') || ! Schema::hasTable('branches')) {
            throw new RuntimeException('Master wilayah dan kolom wilayah user harus terpasang terlebih dahulu.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->json('location_scope')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('location_scope'));
    }
};
