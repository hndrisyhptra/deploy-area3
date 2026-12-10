<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ihld_locations') || Schema::hasTable('lop_ihld_metadata')
            || ! Schema::hasColumn('lops', 'id_lop') || ! Schema::hasColumn('pt2_lops', 'id_pt2_lop')) {
            throw new RuntimeException('Schema IHLD belum siap atau sudah berubah sebagian.');
        }

        Schema::create('ihld_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('area_id');
            $table->string('region', 100);
            $table->string('branch', 100);
            $table->unique(['area_id', 'region', 'branch'], 'ihld_location_unique');
        });

        $locations = [];
        $regions = [
            'JATIM' => ['SIDOARJO', 'SURABAYA', 'MADIUN', 'JEMBER', 'LAMONGAN', 'MALANG'],
            'JATENG DIY' => ['YOGYAKARTA', 'SEMARANG', 'PURWOKERTO', 'PEKALONGAN', 'SURAKARTA', 'MAGELANG'],
            'BALNUS' => ['DENPASAR', 'KUPANG', 'MATARAM', 'FLORES'],
        ];
        foreach ($regions as $region => $branches) {
            foreach ($branches as $branch) {
                $locations[] = ['area_id' => 3, 'region' => $region, 'branch' => $branch];
            }
        }
        DB::table('ihld_locations')->insert($locations);

        Schema::create('lop_ihld_metadata', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lop_id')->nullable()->unique()->constrained('lops', 'id_lop')->cascadeOnDelete();
            $table->foreignId('pt2_lop_id')->nullable()->unique()->constrained('pt2_lops', 'id_pt2_lop')->cascadeOnDelete();
            $table->foreignId('ihld_location_id')->constrained('ihld_locations')->restrictOnDelete();
            $table->string('status_order', 100)->nullable();
            $table->string('tipe_desain', 150)->nullable();
            $table->string('nama_cfu', 100)->nullable();
            $table->string('jenis_program', 255)->nullable();
            $table->string('regional', 100)->nullable();
            $table->string('witel', 100)->nullable();
            $table->string('witel_lama', 100)->nullable();
            $table->decimal('capex_per_port', 20, 2)->nullable();
            $table->unsignedInteger('port_plan')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('lop_ihld_metadata')->exists()) {
            throw new RuntimeException('Metadata IHLD sudah terisi. Pertahankan data ini sebelum rollback.');
        }

        Schema::drop('lop_ihld_metadata');
        Schema::drop('ihld_locations');
    }
};
