<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\IhldLocation;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AdminTifAreaScope
{
    private ?\WeakMap $selections = null;

    public function __construct(private DatabaseSchemaInspector $schema) {}

    public function apply(
        Builder|EloquentBuilder $query,
        ?User $user,
        string $lopTable = 'lops',
        bool $pt2 = false,
        ?string $projectTable = null,
        bool $includeWaspang = false,
    ): void {
        if (! $user || ($user->location_scope === null && $user->role !== 'admin_tif'
            && ! ($includeWaspang && $user->role === 'waspang_tif'))) {
            return;
        }

        $selection = $this->selection($user);
        if (! $selection['area'] || ! $this->schema->hasTables(['ihld_locations', 'lop_ihld_metadata'])) {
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
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        if (in_array($base->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // PT3, PT2 and IHLD can have different collations on the local schema.
            $legacyBranch = "CONVERT(({$legacyBranch}) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        }

        $legacyBranches = $user->location_scope === null && $user->role === 'admin_tif'
            ? $this->legacyBranches($selection['area']) : $this->unambiguousBranches($selection);
        $query->where(function ($scope) use ($metadata, $legacyBranch, $selection, $legacyBranches): void {
            $scope->whereExists((clone $metadata)
                ->join('ihld_locations', 'ihld_locations.id', '=', 'admin_area_meta.ihld_location_id')
                ->tap(fn ($location) => $this->applyLocations($location, $selection)))
                ->orWhere(fn ($legacy) => $legacy->whereNotExists($metadata)
                    ->whereIn(DB::raw($legacyBranch), $legacyBranches));
        });
    }

    /** @return array{area: ?int, districts: array<string, list<string>>} */
    public function selection(User $user): array
    {
        $this->selections ??= new \WeakMap;

        return $this->selections[$user] ??= $this->resolveSelection($user);
    }

    public function label(User $user): string
    {
        $scope = $this->selection($user);
        if (! $scope['area']) {
            return 'Tetapkan cakupan wilayah akun di User Management.';
        }

        $parts = [];
        foreach ($scope['districts'] as $region => $branches) {
            $parts[] = $branches ? $region.' ('.implode(', ', $branches).')' : $region;
        }

        return 'Area '.$scope['area'].' · '.($parts ? implode(' · ', $parts) : 'Semua Region dan Branch');
    }

    private function resolveSelection(User $user): array
    {
        if ($user->location_scope === null) {
            if ($user->role === 'admin_tif') {
                return ['area' => $user->ihldAreaCode(), 'districts' => []];
            }

            $legacy = $user->ihldDistrict();
            if (! empty($legacy['area_id']) && ! empty($legacy['region']) && ! empty($legacy['branch'])) {
                return ['area' => (int) $legacy['area_id'], 'districts' => [$legacy['region'] => [$legacy['branch']]]];
            }

            return ['area' => null, 'districts' => []];
        }

        $area = $user->ihldAreaCode();
        $scope = $user->location_scope;
        $regionIds = $scope['region_ids'];
        $branchIds = $scope['branch_ids'];
        $regions = Region::where('area_id', $user->area_id)->where('is_active', 1)
            ->when($regionIds, fn ($query) => $query->whereKey($regionIds));
        $districts = [];
        if ($branchIds) {
            $branches = Branch::query()->joinSub($regions->select(['id_region', 'name']), 'scope_region',
                'scope_region.id_region', '=', 'branches.region_id')
                ->where('branches.is_active', 1)->whereKey($branchIds)
                ->get(['branches.name', 'scope_region.name as region_name']);
            foreach ($branches as $branch) {
                $districts[IhldLocation::regionKey($branch->region_name)][] = IhldLocation::branchKey($branch->name);
            }
        } elseif ($regionIds) {
            foreach ($regions->pluck('name') as $region) {
                $districts[IhldLocation::regionKey($region)] = [];
            }
        }

        return [
            'area' => ($regionIds || $branchIds) && ! $districts ? null : $area,
            'districts' => $districts,
        ];
    }

    public function applyLocations(Builder|EloquentBuilder $query, array $selection): void
    {
        if (! $selection['area']) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('ihld_locations.area_id', $selection['area']);
        if ($selection['districts']) {
            $query->where(function ($locations) use ($selection) {
                foreach ($selection['districts'] as $region => $branches) {
                    $locations->orWhere(fn ($location) => $location->where('ihld_locations.region', $region)
                        ->when($branches, fn ($branch) => $branch->whereIn('ihld_locations.branch', $branches)));
                }
            });
        }
    }

    public function legacyBranches(int $area): Builder
    {
        // A row without IHLD metadata can be assigned to an area only if its branch name is unambiguous.
        return DB::table('ihld_locations')->select('branch')->groupBy('branch')
            ->havingRaw('MIN(area_id) = ? AND MAX(area_id) = ?', [$area, $area]);
    }

    public function unambiguousBranches(array $selection): Builder
    {
        // A legacy Branch name can be used only when it has one geographic owner.
        $uniqueBranches = DB::table('ihld_locations')->select('branch')->groupBy('branch')->havingRaw('COUNT(*) = 1');
        $locations = DB::table('ihld_locations')->select('branch')->whereIn('branch', $uniqueBranches);
        $this->applyLocations($locations, $selection);

        return $locations;
    }
}
