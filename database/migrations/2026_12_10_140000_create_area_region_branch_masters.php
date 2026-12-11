<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['areas', 'regions', 'branches'] as $table) {
            if (Schema::hasTable($table)) {
                throw new RuntimeException("Tabel {$table} sudah ada. Audit struktur sebelum migrasi master wilayah.");
            }
        }

        Schema::create('areas', function (Blueprint $table) {
            $table->id('id_area');
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $this->auditColumns($table);
        });

        Schema::create('regions', function (Blueprint $table) {
            $table->id('id_region');
            $table->string('code')->unique();
            $table->foreignId('area_id')->nullable()->index()->constrained('areas', 'id_area')->nullOnDelete();
            $table->string('name');
            $this->auditColumns($table);
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id('id_branch');
            $table->string('code')->unique();
            $table->string('kode_branch', 30)->unique();
            $table->string('name');
            $table->string('region', 50)->nullable();
            $table->index(['region', 'name']);
            $table->foreignId('region_id')->nullable()->index()->constrained('regions', 'id_region')->nullOnDelete();
            $this->auditColumns($table);
        });

        DB::transaction(function (): void {
            DB::table('areas')->insert([
                'id_area' => 1,
                'code' => '3',
                'name' => 'Area 3',
                'description' => 'Area 3 Jawa Bali',
                'created_at' => '2026-09-23 20:51:38',
                'updated_at' => '2026-09-23 20:53:20',
            ]);

            $regions = [
                1 => ['JATIM', 'REGION JATIM', '2026-09-23 20:51:51'],
                2 => ['JATENGDIY', 'REGION JATENG DIY', '2026-09-23 20:51:48'],
                3 => ['BALNUS', 'REGION BALNUS', '2026-09-23 20:51:45'],
            ];
            foreach ($regions as $id => [$code, $name, $updatedAt]) {
                DB::table('regions')->insert([
                    'id_region' => $id,
                    'area_id' => 1,
                    'code' => $code,
                    'name' => $name,
                    'created_at' => '2026-09-22 20:15:19',
                    'updated_at' => $updatedAt,
                ]);
            }

            $branches = [
                [2, 'SDA', 'R535', 'SIDOARJO', 1],
                [3, 'SBY', 'R501', 'SURABAYA', 1],
                [4, 'MDN', 'R529', 'MADIUN', 1],
                [5, 'JBR', 'R536', 'JEMBER', 1],
                [6, 'LMG', 'R504', 'LAMONGAN', 1],
                [7, 'MLG', 'R531', 'MALANG', 1],
                [8, 'YGY', 'R409', 'YOGYAKARTA', 2],
                [9, 'SMG', 'R428', 'SEMARANG', 2],
                [10, 'PWT', 'R423', 'PURWOKERTO', 2],
                [11, 'PKL', 'R424', 'PEKALONGAN', 2],
                [12, 'SKA', 'R426', 'SURAKARTA', 2],
                [13, 'MGL', 'R425', 'MAGELANG', 2],
                [14, 'DPS', 'R502', 'DENPASAR', 3],
                [15, 'KPG', 'R547', 'KUPANG', 3],
                [16, 'MTR', 'R546', 'MATARAM', 3],
                [17, 'FLS', 'R505', 'FLORES', 3],
            ];
            DB::table('branches')->insert(array_map(function (array $branch) use ($regions): array {
                [$id, $code, $branchCode, $name, $regionId] = $branch;

                return [
                    'id_branch' => $id,
                    'code' => $code,
                    'kode_branch' => $branchCode,
                    'name' => $name,
                    'region' => $regions[$regionId][1],
                    'region_id' => $regionId,
                    'created_at' => '2026-08-30 06:21:27',
                    'updated_at' => $regions[$regionId][2],
                ];
            }, $branches));
        });
    }

    private function auditColumns(Blueprint $table): void
    {
        $table->tinyInteger('is_active')->default(1)->index();
        $table->unsignedBigInteger('created_by')->nullable()->index();
        $table->unsignedBigInteger('updated_by')->nullable()->index();
        $table->timestamps();
        $table->softDeletes();
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'region_id')) {
            throw new RuntimeException('Lepaskan relasi pengguna sebelum rollback master wilayah.');
        }

        Schema::drop('branches');
        Schema::drop('regions');
        Schema::drop('areas');
    }
};
