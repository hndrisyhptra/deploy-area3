<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'roles', 'lops', 'evidences', 'project_stages'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Preparation PT3 memerlukan tabel {$table}. Periksa baseline dan ledger migration.");
            }
        }
        if (Schema::hasTable('pt3_preparations') || Schema::hasTable('pt3_preparation_documents')
            || Schema::hasColumn('evidences', 'lop_id') || Schema::hasColumn('users', 'area_id')
            || Schema::hasColumn('users', 'branch') || Schema::hasColumn('users', 'region')) {
            throw new RuntimeException('Schema Preparation PT3 sudah terisi sebagian. Rekonsiliasi schema dan ledger sebelum migrasi.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('branch', 100)->nullable();
            $table->string('region', 100)->nullable();
        });

        Schema::table('lops', function (Blueprint $table) {
            $table->index('id_ihld', 'pt3_preparation_ihld_lookup');
        });
        Schema::table('evidences', function (Blueprint $table) {
            $table->unsignedBigInteger('lop_id')->nullable()->index('pt3_evidences_lop_lookup');
        });

        Schema::create('pt3_preparations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lop_id')->unique();
            $table->foreign('lop_id')->references('id_lop')->on('lops')->restrictOnDelete();
            $table->unsignedBigInteger('project_id')->unique();
            $table->string('ihld_key', 100)->unique();
            $table->string('district', 100);
            $table->string('review_status', 20)->default('draft');
            $table->unsignedBigInteger('prepared_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->unsignedBigInteger('reviewed_document_id')->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->unsignedBigInteger('mitra_id')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('drm_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
            $table->index(['district', 'review_status', 'id'], 'pt3_preparation_inbox');
            $table->index(['review_status', 'id'], 'pt3_preparation_review');
        });

        Schema::create('pt3_preparation_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preparation_id')->constrained('pt3_preparations')->restrictOnDelete();
            $table->string('category', 30);
            $table->string('path');
            $table->string('original_name');
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamps();
            $table->index(['preparation_id', 'category', 'id'], 'pt3_preparation_documents_by_category');
        });

        DB::table('roles')->insertOrIgnore([
            ['code' => 'admin_tif', 'name' => 'Admin TIF', 'description' => 'Menyiapkan master data dan berkas DRM PT3.', 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'waspang_tif', 'name' => 'Waspang TIF', 'description' => 'Verifikasi Go Deploy, assign Mitra dan approval eviden PT3 di district penugasan.', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('roles')->where('code', 'waspang')->update(['name' => 'Mitra', 'updated_at' => now()]);

        $stage = [
            'label' => 'DRM',
            'phase_group' => 'persiapan',
            'color' => 'amber',
            'sequence' => null,
            'is_active' => true,
            'updated_at' => now(),
        ];

        if (DB::table('project_stages')->where('code', 'drm')->exists()) {
            DB::table('project_stages')->where('code', 'drm')->update($stage);
        } else {
            DB::table('project_stages')->insert($stage + ['code' => 'drm', 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        $roleIds = DB::table('roles')->whereIn('code', ['admin_tif', 'waspang_tif'])->pluck('id_roles');
        if (DB::table('pt3_preparations')->exists()
            || DB::table('users')->whereIn('role_id', $roleIds)->exists()
            || DB::table('users')->whereNotNull('area_id')->orWhereNotNull('branch')->orWhereNotNull('region')->exists()) {
            throw new RuntimeException('Preparation PT3 sudah digunakan. Pulihkan melalui backup atau prosedur rollback data yang disetujui.');
        }

        DB::table('project_stages')->where('code', 'drm')->update([
            'label' => 'Proses DRM', 'is_active' => false, 'sequence' => 3, 'updated_at' => now(),
        ]);
        DB::table('roles')->where('code', 'waspang')->update(['name' => 'Inputer', 'updated_at' => now()]);
        DB::table('roles')->whereIn('id_roles', $roleIds)->delete();

        Schema::dropIfExists('pt3_preparation_documents');
        Schema::dropIfExists('pt3_preparations');
        Schema::table('lops', fn (Blueprint $table) => $table->dropIndex('pt3_preparation_ihld_lookup'));
        Schema::table('evidences', function (Blueprint $table) {
            $table->dropIndex('pt3_evidences_lop_lookup');
            $table->dropColumn('lop_id');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['area_id', 'branch', 'region']));
    }
};
