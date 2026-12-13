<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lops', 'id_lop') || ! Schema::hasColumn('pt2_lops', 'id_pt2_lop')) {
            throw new RuntimeException('Tabel LOP PT3 dan PT2 harus tersedia sebelum membuat data Closing.');
        }

        Schema::create('lop_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lop_id')->nullable()->unique()->constrained('lops', 'id_lop')->restrictOnDelete();
            $table->foreignId('pt2_lop_id')->nullable()->unique()->constrained('pt2_lops', 'id_pt2_lop')->restrictOnDelete();
            foreach (['request', 'appointment', 'ct', 'ut', 'lact'] as $step) {
                $table->timestamp($step.'_at')->nullable();
                $table->foreignId($step.'_by')->nullable()->constrained('users', 'id_user')->nullOnDelete();
                $table->string($step.'_path')->nullable();
            }
            $table->index(['appointment_at', 'lact_at']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('lop_closings')->exists()) {
            throw new RuntimeException('Data Closing sudah terisi. Cadangkan dan rekonsiliasi data sebelum rollback.');
        }

        Schema::dropIfExists('lop_closings');
    }
};
