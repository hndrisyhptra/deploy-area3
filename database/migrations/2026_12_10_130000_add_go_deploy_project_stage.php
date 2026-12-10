<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pt3_preparations') || ! Schema::hasTable('project_stages')) {
            throw new RuntimeException('Master tahapan dan Preparation PT3 diperlukan.');
        }

        DB::table('project_stages')->insert([
            'code' => 'go_deploy',
            'label' => 'Verifikasi Go Deploy',
            'phase_group' => 'persiapan',
            'sequence' => null,
            'color' => 'blue',
            'is_active' => true,
            'description' => 'BOQ Plan siap. Waspang TIF memverifikasi dan menugaskan Mitra.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (DB::table('lops')->where('status_progress', 'go_deploy')->orWhere('status_progress_before_hold', 'go_deploy')->exists()
            || DB::table('lop_stage_histories')->where('stage_code', 'go_deploy')->exists()) {
            throw new RuntimeException('Verifikasi Go Deploy sudah dipakai oleh LOP atau histori tahapan.');
        }

        DB::table('project_stages')->where('code', 'go_deploy')->delete();
    }
};
