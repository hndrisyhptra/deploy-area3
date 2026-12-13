<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pt3_closing_documents', function (Blueprint $table): void {
            $table->json('generated_photos')->nullable();
            $table->string('baut_source_path')->nullable();
        });
        if (Schema::hasTable('lact_generates')) {
            Schema::table('lact_generates', fn (Blueprint $table) => $table->unsignedBigInteger('baut_source_id')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lact_generates', 'baut_source_id')) {
            Schema::table('lact_generates', fn (Blueprint $table) => $table->dropColumn('baut_source_id'));
        }
        Schema::table('pt3_closing_documents', fn (Blueprint $table) => $table
            ->dropColumn(['generated_photos', 'baut_source_path']));
    }
};
