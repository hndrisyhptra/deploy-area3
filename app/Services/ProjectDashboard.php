<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\Project;
use App\Models\Pt2Project;
use App\Models\Pt3Preparation;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectDashboard
{
    public const REGIONS = [
        'JATIM' => ['SIDOARJO', 'SURABAYA', 'MADIUN', 'JEMBER', 'LAMONGAN', 'MALANG'],
        'JATENG DIY' => ['YOGYAKARTA', 'SEMARANG', 'PURWOKERTO', 'PEKALONGAN', 'SURAKARTA', 'MAGELANG'],
        'BALNUS' => ['DENPASAR', 'KUPANG', 'MATARAM', 'FLORES'],
    ];

    private const OTHER_REGION = 'Belum dipetakan';

    public const CATEGORIES = [
        'PT 3' => 'program.pt3',
        'PT 2' => 'program.pt2',
        Pt2Project::PROGRAM_UNTSEL => 'program.pt2-untsel',
    ];

    private const METRICS = [
        'preparation' => 'Inisiasi',
        'survey' => 'Survey',
        'perizinan' => 'Perizinan',
        'drm' => 'DRM',
        'go_deploy' => 'Verifikasi Go Deploy',
        'material_delivery' => 'Material Delivery',
        'persiapan_instalasi' => 'Persiapan Instalasi',
        'instalasi' => 'Instalasi',
        'finishing' => 'Finishing',
        'fi_ogp_golive' => 'FI-OGP / SDI',
        'golive' => 'GoLive',
        'hold' => 'Hold',
        'drop' => 'Drop',
        'total' => 'Total LOP',
    ];

    private const SUMMARY_METRICS = [
        'boq_ready' => 'BOQ Ready', 'belum_boq' => 'Belum BOQ', 'assigned' => 'Sudah Assign',
        'unassigned' => 'Belum Assign', 'waiting' => 'On Progress', 'completed' => 'GoLive',
        'preparation_phase' => 'Preparation', 'installation_phase' => 'Instalasi',
        'finish_phase' => 'Finishing / GoLive',
    ];

    private const PREPARATION = ['preparation', 'survey', 'perizinan', 'drm', 'go_deploy', 'material_delivery', 'persiapan_instalasi'];

    private const ACTIVE = ['survey', 'perizinan', 'drm', 'go_deploy', 'material_delivery', 'persiapan_instalasi', 'instalasi', 'finishing', 'fi_ogp_golive'];

    public function __construct(private DatabaseSchemaInspector $schema) {}

    public function data(Request $request): array
    {
        $filters = $this->filters($request);
        $scoped = $request->user()->role === 'waspang_tif';
        $configured = $request->user()->location_scope !== null;
        $district = $scoped && ! $configured ? ($request->user()->ihldDistrict() ?? []) : null;
        $category = $filters['category'] ?? null;
        $groups = $this->rows($filters, $district, $request->user())->select('category', 'branch', 'location_region', 'metric')
            ->selectRaw('COUNT(*) AS lop_count, SUM(boq_ready) AS boq_count, SUM(assigned) AS assigned_count')
            ->groupBy('category', 'branch', 'location_region', 'metric')
            ->orderBy('branch')
            ->get();

        $empty = array_fill_keys(array_keys(self::METRICS), 0);
        $categoryTotals = array_fill_keys(array_keys(self::CATEGORIES), 0);
        $regularPrograms = collect(array_keys(self::CATEGORIES))->when($category, fn ($categories) => $categories->filter(fn ($value) => $value === $category));
        $branchRegions = $this->branchRegions();
        $regionMapping = self::REGIONS + [self::OTHER_REGION => []];
        $statsByRegion = [];
        $progress = [];
        $stageCube = [];
        $totals = $empty;
        $boqReady = 0;
        $assignedLop = 0;

        foreach ($groups as $group) {
            $groupRegion = $group->location_region ?? $district['region'] ?? $branchRegions[$group->branch] ?? self::OTHER_REGION;
            $groupBranch = $group->branch;
            if ($groupRegion === self::OTHER_REGION) {
                $regionMapping[self::OTHER_REGION][$groupBranch] = $groupBranch;
            }
            $count = (int) $group->lop_count;
            $assignedCount = (int) $group->assigned_count;
            $boqReady += (int) $group->boq_count;
            $assignedLop += $assignedCount;
            $categoryTotals[$group->category] += $count;
            $totals[$group->metric] += $count;
            $totals['total'] += $count;

            $summary = ['total' => $count, 'assigned' => $assignedCount,
                'waiting' => in_array($group->metric, self::ACTIVE, true) ? $count : 0,
                'completed' => $group->metric === 'golive' ? $count : 0];
            foreach ($summary as $key => $value) {
                $statsByRegion[$groupRegion][$key] = ($statsByRegion[$groupRegion][$key] ?? 0) + $value;
                $statsByRegion[$groupRegion]['branches'][$groupBranch][$key] = ($statsByRegion[$groupRegion]['branches'][$groupBranch][$key] ?? 0) + $value;
            }

            $phase = $this->phase($group->category, $group->metric);
            $progress[$groupRegion]['programs'][$group->category][$phase] = ($progress[$groupRegion]['programs'][$group->category][$phase] ?? 0) + $count;
            $progress[$groupRegion]['branches'][$groupBranch][$group->category][$phase] = ($progress[$groupRegion]['branches'][$groupBranch][$group->category][$phase] ?? 0) + $count;

            $stageCube[$groupRegion][$groupBranch][$group->category] ??= [
                'region' => $groupRegion, 'branch' => $groupBranch, 'program' => $group->category,
            ] + $empty;
            $stageCube[$groupRegion][$groupBranch][$group->category][$group->metric] += $count;
            $stageCube[$groupRegion][$groupBranch][$group->category]['total'] += $count;
        }

        $matrixData = [];
        $percent = static fn ($value, $total) => $total > 0 ? (int) round($value * 100 / $total) : 0;
        $emptyPhases = ['preparation' => 0, 'instalasi' => 0, 'finishing' => 0];
        $regionOrder = array_fill_keys(array_keys($regionMapping), []);
        $statsByRegion = array_intersect_key(array_replace($regionOrder, $statsByRegion), $statsByRegion);
        foreach ($statsByRegion as $regionName => &$stats) {
            $stats['region'] = $regionName;
            $stats['percent'] = $percent($stats['completed'], $stats['total']);
            $regionMatrix = ['region' => $regionName, 'programs' => [], 'branches' => []];

            foreach ($regularPrograms as $program) {
                $regionMatrix['programs'][$program] = ($progress[$regionName]['programs'][$program] ?? []) + $emptyPhases;
            }
            foreach ($stats['branches'] as $branchName => &$branchStats) {
                $branchStats['name'] = (string) $branchName;
                $branchStats['percent'] = $percent($branchStats['completed'], $branchStats['total']);
                $branchMatrix = ['name' => (string) $branchName, 'programs' => []];
                foreach ($regularPrograms as $program) {
                    $branchMatrix['programs'][$program] = ($progress[$regionName]['branches'][$branchName][$program] ?? []) + $emptyPhases;
                }
                $regionMatrix['branches'][] = $branchMatrix;
            }
            unset($branchStats);
            $matrixData[] = $regionMatrix;
        }
        unset($stats);

        $regionMapping[self::OTHER_REGION] = array_values($regionMapping[self::OTHER_REGION]);
        if ($configured) {
            $regionMapping = $groups->groupBy(fn ($group) => $group->location_region ?? $branchRegions[$group->branch] ?? self::OTHER_REGION)
                ->map(fn ($rows) => $rows->pluck('branch')->unique()->sort()->values()->all())->all();
        } elseif ($scoped) {
            $regionMapping = $district ? [$district['region'] => [$district['branch']]] : [];
        }

        $statusOptions = array_diff_key(self::METRICS, ['total' => true]);
        $completedApproval = $totals['golive'];

        return [
            'categories' => self::CATEGORIES,
            'categoryTotals' => $categoryTotals,
            'regularPrograms' => $regularPrograms,
            'allPrograms' => array_keys(self::CATEGORIES),
            'regionMapping' => $regionMapping,
            'statusOptions' => $statusOptions,
            'totals' => $totals,
            'totalLop' => $totals['total'],
            'boqReady' => $boqReady,
            'assignedLop' => $assignedLop,
            'onProgress' => array_sum(array_intersect_key($totals, array_flip(self::ACTIVE))),
            'completedApproval' => $completedApproval,
            'completionRate' => $percent($completedApproval, $totals['total']),
            'statsByRegion' => array_values($statsByRegion),
            'matrixData' => $matrixData,
            'stageCube' => collect($stageCube)->flatten(2)->values(),
            'dashboardFilters' => $filters,
            'branchDashboard' => $scoped,
            'locationLabel' => ($configured || $scoped || $request->user()->role === 'admin_tif')
                ? app(AdminTifAreaScope::class)->label($request->user()) : null,
        ];
    }

    public function details(Request $request, bool $usesReadonlyPt2): array
    {
        $filters = $this->filters($request);
        $scoped = $request->user()->role === 'waspang_tif';
        $district = $scoped && $request->user()->location_scope === null ? ($request->user()->ihldDistrict() ?? []) : null;
        $metric = $filters['detail'] ?? 'total';
        $rows = $this->rows($filters, $district, $request->user());
        match ($metric) {
            'total' => null,
            'boq_ready' => $rows->where('boq_ready', 1),
            'belum_boq' => $rows->where('boq_ready', 0),
            'assigned' => $rows->where('assigned', 1),
            'unassigned' => $rows->where('assigned', 0),
            'waiting' => $rows->whereIn('metric', self::ACTIVE),
            'completed' => $rows->where('metric', 'golive'),
            'preparation_phase' => $rows->whereIn('metric', self::PREPARATION),
            'installation_phase' => $rows->where(fn (Builder $query) => $query->where('metric', 'instalasi')
                ->orWhere(fn (Builder $pt3) => $pt3->where('category', 'PT 3')->where('metric', 'finishing'))),
            'finish_phase' => $rows->where(fn (Builder $query) => $query->whereIn('metric', ['fi_ogp_golive', 'golive'])
                ->orWhere(fn (Builder $pt2) => $pt2->where('category', '!=', 'PT 3')->where('metric', 'finishing'))),
            default => $rows->where('metric', $metric),
        };
        $page = $rows->orderBy('category')->orderByDesc('lop_id')->paginate(25);
        $result = $page->getCollection()->values()->map(function (object $lop, int $index) use ($page, $usesReadonlyPt2, $scoped): array {
            $params = $lop->category === 'PT 3' || $usesReadonlyPt2
                ? ['lop_id' => $lop->lop_id]
                : ['project_id' => $lop->project_id, 'show_all_lops' => 1];

            return [
                'no' => $page->firstItem() + $index,
                'lop_id' => (int) $lop->lop_id,
                'pid' => $lop->id_ihld ?: ($lop->pid ?: '—'),
                'project_name' => $lop->project_name,
                'lop_name' => $lop->lop_name,
                'branch' => $lop->branch,
                'sto' => $lop->sto ?: '—',
                'program' => $lop->category,
                'status_label' => match (true) {
                    $lop->metric === 'golive' => 'GoLive',
                    $lop->status_progress === 'go_deploy' => 'Verifikasi Go Deploy · '.(Pt3Preparation::STATUSES[$lop->review_status] ?? 'Menunggu Verifikasi'),
                    $lop->status_progress === 'drm' => Pt3Preparation::STATUSES[$lop->review_status] ?? 'DRM',
                    $lop->metric === 'fi_ogp_golive' && $lop->sdi_approval_status === 'pending' => 'Menunggu Verifikasi SDI',
                    $lop->status_progress === 'fi_ogp_golive' => 'FI-OGP GoLive',
                    filled($lop->status_progress) => Str::headline($lop->status_progress),
                    default => self::METRICS[$lop->metric],
                },
                'detail_url' => $scoped ? $this->inboxDetailUrl($lop) : route(self::CATEGORIES[$lop->category], $params),
            ];
        });

        return [
            'title' => implode(' · ', array_filter([
                self::METRICS[$metric] ?? self::SUMMARY_METRICS[$metric],
                $filters['category'] ?? null, $filters['region'] ?? null, $filters['branch'] ?? null,
            ])),
            'rows' => $result,
            'count' => $page->total(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ];
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'category' => ['nullable', Rule::in(array_keys(self::CATEGORIES))],
            'region' => 'nullable|string|max:100',
            'branch' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(array_keys(array_diff_key(self::METRICS, ['total' => true])))],
            'detail' => ['nullable', Rule::in(array_keys(self::METRICS + self::SUMMARY_METRICS))],
        ]);
    }

    private function branchRegions(): array
    {
        $branchRegions = [];
        foreach (self::REGIONS as $region => $branches) {
            $branchRegions += array_fill_keys($branches, $region);
        }

        return $branchRegions;
    }

    private function rows(array $filters, ?array $district, User $user): Builder
    {
        $region = $filters['region'] ?? null;
        $query = DB::query()->fromSub($this->lopRows($district, $user), 'lop_progress')
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['branch'] ?? null, fn (Builder $query, string $branch) => $query->where('branch', $branch))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('metric', $status));
        if ($district !== null && $region && $region !== ($district['region'] ?? null)) {
            $query->whereRaw('1 = 0');
        } elseif ($district === null && $region !== null) {
            $query->where(fn (Builder $rows) => $rows->where('location_region', $region)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('location_region')
                    ->when($region === self::OTHER_REGION,
                        fn (Builder $other) => $other->whereNotIn('branch', array_keys($this->branchRegions())),
                        fn (Builder $mapped) => $mapped->whereIn('branch', self::REGIONS[$region] ?? []))));
        }

        return $query;
    }

    private function phase(string $category, string $metric): string
    {
        return match (true) {
            in_array($metric, self::PREPARATION, true) => 'preparation',
            in_array($metric, ['hold', 'drop'], true) => 'paused',
            $metric === 'instalasi', $category === 'PT 3' && $metric === 'finishing' => 'instalasi',
            default => 'finishing',
        };
    }

    private function lopRows(?array $district, User $user): Builder
    {
        $hasPreparation = $this->schema->hasTable('pt3_preparations');
        $pt3Lops = DB::table('lops as l')
            ->join('projects as p', 'p.id_project', '=', 'l.project_id')
            ->when($hasPreparation, fn (Builder $query) => $query->leftJoin('pt3_preparations as prep', 'prep.lop_id', '=', 'l.id_lop'))
            ->whereIn('p.program', Project::PT3_INTERNAL_PROGRAMS)
            ->where(fn (Builder $query) => $query->where('p.customer_id', 1)->orWhereNull('p.customer_id'))
            ->selectRaw("l.id_lop AS lop_id, p.id_project AS project_id, l.id_ihld, l.lop_name,
                p.project_name, p.pid, l.sto, l.status_progress, l.sdi_approval_status, 'PT 3' AS category");

        $reviewStatus = $hasPreparation ? 'prep.review_status' : 'NULL';
        $assignment = 'EXISTS (SELECT 1 FROM pro_assign a WHERE a.project_id = l.project_id)';
        if ($hasPreparation) {
            $assignment = "CASE WHEN prep.lop_id IS NOT NULL THEN prep.mitra_id IS NOT NULL ELSE {$assignment} END";
        }
        $pt3BoqReady = Lop::boqPlanReadySql('l');
        $pt3Lops->selectRaw("{$reviewStatus} AS review_status,
            CASE WHEN {$assignment} THEN 1 ELSE 0 END AS assigned,
            CASE WHEN {$pt3BoqReady} THEN 1 ELSE 0 END AS boq_ready,
            CASE
                WHEN l.status_progress IN ('hold', 'drop') THEN LOWER(l.status_progress)
                WHEN l.is_golive = 1 OR l.status_progress = 'golive' THEN 'golive'
                WHEN l.status_progress = 'drm' AND {$reviewStatus} IN ('pending', 'verified') THEN 'go_deploy'
                WHEN l.status_progress IN ('survey', 'perizinan', 'drm', 'go_deploy', 'material_delivery', 'persiapan_instalasi', 'instalasi', 'finishing', 'fi_ogp_golive') THEN LOWER(l.status_progress)
                WHEN l.status_progress = 'pengukuran' THEN 'instalasi'
                ELSE 'preparation'
            END AS metric");

        $pt2Lops = DB::table('pt2_lops as l')
            ->join('pt2_projects as p', 'p.id_pt2_project', '=', 'l.pt2_project_id')
            ->selectRaw("l.id_pt2_lop AS lop_id, p.id_pt2_project AS project_id, l.id_ihld, l.lop_name,
                p.project_name, p.pid, l.sto, l.status_progress, l.sdi_approval_status,
                CASE WHEN p.program = ? THEN ? ELSE 'PT 2' END AS category,
                NULL AS review_status,
                CASE WHEN EXISTS (SELECT 1 FROM pt2_assignments a WHERE a.pt2_lop_id = l.id_pt2_lop) THEN 1 ELSE 0 END AS assigned,
                CASE WHEN EXISTS (
                    SELECT 1 FROM pt2_boq_items b WHERE b.pt2_lop_id = l.id_pt2_lop AND b.quantity_plan IS NOT NULL
                ) THEN 1 ELSE 0 END AS boq_ready,
                CASE
                    WHEN l.status_progress IN ('hold', 'drop') THEN LOWER(l.status_progress)
                    WHEN l.is_golive = 1 OR l.status_progress = 'golive' THEN 'golive'
                    WHEN l.status_progress IN ('instalasi', 'progress') THEN 'instalasi'
                    WHEN l.status_progress = 'survey' THEN 'survey'
                    WHEN l.status_progress IN ('finishing', 'finish', 'dismantle', 'mancore', 'complete', 'done') THEN 'finishing'
                    WHEN l.status_progress = 'fi_ogp_golive' THEN 'fi_ogp_golive'
                    ELSE 'preparation'
                END AS metric", [Pt2Project::PROGRAM_UNTSEL, Pt2Project::PROGRAM_UNTSEL]);

        $this->applyDistrict($pt3Lops, $district, 'lop_id', 'l.id_lop', "UPPER(TRIM(l.branch))", $user);
        $this->applyDistrict($pt2Lops, $district, 'pt2_lop_id', 'l.id_pt2_lop', "UPPER(TRIM(COALESCE(NULLIF(TRIM(l.branch), ''), p.branch)))", $user);
        $areaScope = app(AdminTifAreaScope::class);
        $areaScope->apply($pt3Lops, $user, 'l');
        $areaScope->apply($pt2Lops, $user, 'l', true, 'p');

        // The branch column must occupy the same position in both sides of the UNION.
        return $this->normalizeTextColumns($pt3Lops)->unionAll($this->normalizeTextColumns($pt2Lops));
    }

    private function applyDistrict(Builder $rows, ?array $district, string $metadataKey, string $lopKey, string $legacyBranch, User $user): void
    {
        if ($user->location_scope !== null && $this->schema->hasTables(['lop_ihld_metadata', 'ihld_locations'])) {
            $rows->leftJoin('lop_ihld_metadata as dashboard_meta', "dashboard_meta.{$metadataKey}", '=', $lopKey)
                ->leftJoin('ihld_locations as dashboard_location', 'dashboard_location.id', '=', 'dashboard_meta.ihld_location_id')
                ->selectRaw('dashboard_location.region AS location_region');
            // Use the canonical name, including SOLO → SURAKARTA, on both sides of the UNION.
            $locationBranch = 'dashboard_location.branch';
            if (in_array($rows->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $locationBranch = 'CONVERT(dashboard_location.branch USING utf8mb4) COLLATE utf8mb4_unicode_ci';
                $legacyBranch = "CONVERT(({$legacyBranch}) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            }
            $rows->selectRaw("COALESCE({$locationBranch}, CASE WHEN {$legacyBranch} = 'SOLO' THEN 'SURAKARTA' ELSE {$legacyBranch} END) AS branch");

            return;
        }

        $rows->selectRaw('NULL AS location_region');
        if ($district === null) {
            $rows->selectRaw("COALESCE(NULLIF({$legacyBranch}, ''), '—') AS branch");

            return;
        }

        $branch = $district['branch'] ?? '';
        $rows->selectRaw('? AS branch', [$branch]);
        if ($branch === '' || empty($district['area_id']) || empty($district['region'])) {
            $rows->whereRaw('1 = 0');

            return;
        }

        $branches = $branch === 'SURAKARTA' ? [$branch, 'SOLO'] : [$branch];
        $hasMetadata = $this->schema->hasTables(['lop_ihld_metadata', 'ihld_locations']);
        $rows->where(function (Builder $scope) use ($district, $branches, $hasMetadata, $metadataKey, $lopKey, $legacyBranch): void {
            $metadata = DB::table('lop_ihld_metadata as meta')->selectRaw('1')->whereColumn("meta.{$metadataKey}", $lopKey);
            if ($hasMetadata) {
                $scope->whereExists((clone $metadata)->join('ihld_locations as location', 'location.id', '=', 'meta.ihld_location_id')
                    ->where('location.area_id', $district['area_id'])->where('location.region', $district['region'])
                    ->where('location.branch', $district['branch']));
            }

            $scope->orWhere(fn (Builder $legacy) => $legacy->whereIn(DB::raw($legacyBranch), $branches)
                ->when($hasMetadata, fn (Builder $query) => $query->whereNotExists($metadata)));
        });
    }

    private function inboxDetailUrl(object $lop): ?string
    {
        if ($lop->category === 'PT 3') {
            return in_array($lop->review_status, ['pending', 'returned', 'verified', 'assigned'], true)
                ? route('pt3.preparation.show', $lop->lop_id)
                : null;
        }

        return $lop->id_ihld ? route('pt3.preparation.index', [
            'category' => $lop->category === Pt2Project::PROGRAM_UNTSEL ? 'pt2_untsel' : 'pt2',
            'search' => $lop->id_ihld,
        ]) : null;
    }

    private function normalizeTextColumns(Builder $rows): Builder
    {
        if (! in_array($rows->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $rows;
        }

        // Tabel PT3 dan PT2 pada skema legacy memakai collation berbeda.
        // Samakan hasil teks sebelum UNION tanpa mengubah schema sumber.
        $query = $rows->newQuery()->fromSub($rows, 'category_rows')->select('lop_id', 'project_id', 'assigned', 'boq_ready');
        foreach (['id_ihld', 'lop_name', 'project_name', 'pid', 'sto', 'status_progress', 'sdi_approval_status', 'category', 'branch', 'location_region', 'review_status', 'metric'] as $column) {
            $query->selectRaw("CONVERT(`{$column}` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `{$column}`");
        }

        return $query;
    }
}
