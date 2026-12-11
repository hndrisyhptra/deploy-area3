<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AdminTifAreaScope
{
    public function __construct(private DatabaseSchemaInspector $schema) {}

    public function apply(
        Builder|EloquentBuilder $query,
        ?User $user,
        string $lopTable = 'lops',
        bool $pt2 = false,
        ?string $projectTable = null,
        bool $includeWaspang = false,
    ): void {
        $isWaspang = $includeWaspang && $user?->role === 'waspang_tif';
        if ($user?->role !== 'admin_tif' && ! $isWaspang) {
            return;
        }

        $district = $isWaspang ? $user->ihldDistrict() : null;
        $area = $isWaspang ? (int) ($district['area_id'] ?? 0) : $user->ihldAreaCode();
        if (! $area || ($isWaspang && (empty($district['region']) || empty($district['branch'])))
            || ! $this->schema->hasTables(['ihld_locations', 'lop_ihld_metadata'])) {
            $query->whereRaw('1 = 0');

            return;
        }

        $metadataKey = $pt2 ? 'pt2_lop_id' : 'lop_id';
        $lopKey = $pt2 ? 'id_pt2_lop' : 'id_lop';
        $metadata = DB::table('lop_ihld_metadata as admin_area_meta')->selectRaw('1')
            ->whereColumn("admin_area_meta.{$metadataKey}", "{$lopTable}.{$lopKey}");
        $branchColumn = "{$lopTable}.branch";
        if ($pt2) {
            $projectBranch = $projectTable
                ? "{$projectTable}.branch"
                : "(SELECT area_parent.branch FROM pt2_projects AS area_parent WHERE area_parent.id_pt2_project = {$lopTable}.pt2_project_id)";
            $branchColumn = "COALESCE(NULLIF(TRIM({$branchColumn}), ''), {$projectBranch})";
        }
        $branch = "UPPER(TRIM({$branchColumn}))";
        $legacyBranch = "CASE WHEN {$branch} = 'SOLO' THEN 'SURAKARTA' ELSE {$branch} END";
        if (in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // PT3, PT2 and IHLD can have different collations on the local schema.
            $legacyBranch = "CONVERT(({$legacyBranch}) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        }

        $query->where(function ($scope) use ($metadata, $area, $legacyBranch, $district): void {
            $legacyBranches = $this->legacyBranches($area);
            if ($district) {
                $legacyBranches->where('branch', $district['branch'])
                    ->havingRaw('MIN(region) = ? AND MAX(region) = ?', [$district['region'], $district['region']]);
            }
            $scope->whereExists((clone $metadata)
                ->join('ihld_locations as admin_area_location', 'admin_area_location.id', '=', 'admin_area_meta.ihld_location_id')
                ->where('admin_area_location.area_id', $area)
                ->when($district, fn ($location) => $location->where('admin_area_location.region', $district['region'])
                    ->where('admin_area_location.branch', $district['branch'])))
                ->orWhere(fn ($legacy) => $legacy->whereNotExists($metadata)
                    ->whereIn(DB::raw($legacyBranch), $legacyBranches));
        });
    }

    public function legacyBranches(int $area): Builder
    {
        // A row without IHLD metadata can be assigned to an area only if its branch name is unambiguous.
        return DB::table('ihld_locations')->select('branch')->groupBy('branch')
            ->havingRaw('MIN(area_id) = ? AND MAX(area_id) = ?', [$area, $area]);
    }
}
