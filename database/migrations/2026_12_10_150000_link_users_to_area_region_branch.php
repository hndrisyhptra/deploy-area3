<?php

use App\Models\IhldLocation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumns('users', ['area_id', 'region', 'branch'])
            || Schema::hasColumn('users', 'legacy_area_code')
            || Schema::hasColumn('users', 'region_id')
            || Schema::hasColumn('users', 'branch_id')) {
            throw new RuntimeException('Kolom wilayah users sudah berubah atau migrasi hanya terpasang sebagian.');
        }

        $areas = DB::table('areas')->where('is_active', 1)->whereNull('deleted_at')->pluck('id_area', 'code');
        $regions = DB::table('regions')->where('is_active', 1)->whereNull('deleted_at')->whereNotNull('area_id')->get()
            ->keyBy(fn ($region) => $region->area_id.'|'.IhldLocation::regionKey($region->name));
        $branches = DB::table('branches')->where('is_active', 1)->whereNull('deleted_at')->whereNotNull('region_id')->get()
            ->keyBy(fn ($branch) => $branch->region_id.'|'.IhldLocation::branchKey($branch->name));

        if ($areas->isEmpty() || $regions->isEmpty() || $branches->isEmpty()) {
            throw new RuntimeException('Master Area, Region, dan Branch harus terisi sebelum migrasi users.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_area_code')->nullable();
            $table->foreignId('region_id')->nullable()->index()->constrained('regions', 'id_region')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->index()->constrained('branches', 'id_branch')->restrictOnDelete();
        });

        DB::transaction(function () use ($areas, $regions, $branches): void {
            DB::table('users')->whereNotNull('area_id')->select('id_user', 'area_id', 'region', 'branch')
                ->chunkById(500, function ($users) use ($areas, $regions, $branches): void {
                    foreach ($users as $user) {
                        $areaId = $areas->get($user->area_id);
                        $region = $regions->get($areaId.'|'.IhldLocation::regionKey($user->region));
                        $branch = $branches->get($region?->id_region.'|'.IhldLocation::branchKey($user->branch));

                        DB::table('users')->where('id_user', $user->id_user)->update([
                            'legacy_area_code' => $user->area_id,
                            'area_id' => $areaId,
                            'region_id' => $region?->id_region,
                            'branch_id' => $branch?->id_branch,
                        ]);
                    }
                }, 'id_user');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index('area_id');
            $table->foreign('area_id')->references('id_area')->on('areas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['area_id']);
            $table->dropForeign(['region_id']);
            $table->dropForeign(['branch_id']);
            $table->dropIndex(['area_id']);
            $table->dropIndex(['region_id']);
            $table->dropIndex(['branch_id']);
        });
        DB::table('users')->update(['area_id' => DB::raw('legacy_area_code')]);
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['region_id', 'branch_id', 'legacy_area_code']));
    }
};
