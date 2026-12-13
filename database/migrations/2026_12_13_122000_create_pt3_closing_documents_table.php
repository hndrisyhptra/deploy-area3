<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lop_closings', 'ut_at') || ! Schema::hasColumn('lops', 'id_lop')
            || ! Schema::hasColumn('users', 'id_user') || Schema::hasTable('pt3_closing_documents')) {
            throw new RuntimeException('Periksa schema LOP, Closing, dan ledger sebelum membuat dokumen PT3.');
        }

        Schema::create('pt3_closing_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lop_id')->constrained('lops', 'id_lop')->restrictOnDelete();
            $table->string('kind', 8);
            $table->json('field_values');
            $table->json('photos');
            $table->unsignedInteger('revision')->default(0);
            $table->string('generated_path')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users', 'id_user')->nullOnDelete();
            $table->timestamps();
            $table->unique(['lop_id', 'kind']);
        });
    }

    public function down(): void
    {
        if (DB::table('pt3_closing_documents')->exists()) {
            throw new RuntimeException('Dokumen Closing PT3 sudah tercatat. Cadangkan data dan berkas sebelum rollback.');
        }

        Schema::dropIfExists('pt3_closing_documents');
    }
};
