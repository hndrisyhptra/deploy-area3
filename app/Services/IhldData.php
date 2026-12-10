<?php

namespace App\Services;

use App\Models\LopIhldMetadata;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\Pt2Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IhldData
{
    public const CATEGORIES = ['pt3' => 'PT3', 'pt2' => 'PT2', 'pt2_untsel' => 'PT2 UNTSEL'];

    public const PT2_STATUSES = [
        'inisiasi' => 'Inisiasi', 'survey' => 'Survey', 'instalasi' => 'Instalasi',
        'finishing' => 'Finishing', 'fi_ogp_golive' => 'FI-OGP GoLive',
        'golive' => 'GoLive', 'hold' => 'Hold', 'drop' => 'Drop',
    ];

    public function __construct(private DatabaseSchemaInspector $schema) {}

    public function summary(Builder $query, string $category): array
    {
        $boq = $this->boqExists($category === 'pt3');
        $row = (clone $query)->selectRaw("
            COUNT(*) AS total,
            SUM(CASE WHEN {$boq} THEN 1 ELSE 0 END) AS boq_ready,
            SUM(CASE WHEN COALESCE(l.is_golive, 0) = 0 AND COALESCE(l.status_progress, '') NOT IN ('golive', 'drop') THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN l.status_progress = 'drop' THEN 1 ELSE 0 END) AS drop_count
        ")->first();

        return array_map('intval', (array) $row);
    }

    public function query(string $category, array $filters = []): Builder
    {
        $pt3 = $category === 'pt3';
        $branch = $this->branchColumn($pt3);
        $query = $pt3
            ? DB::table('lops as l')->join('projects as p', 'p.id_project', '=', 'l.project_id')
            : DB::table('pt2_lops as l')->join('pt2_projects as p', 'p.id_pt2_project', '=', 'l.pt2_project_id');
        $query->whereNotNull('l.id_ihld')->where('l.id_ihld', '!=', '');

        if ($pt3) {
            $query->whereIn('p.program', Project::PT3_INTERNAL_PROGRAMS)
                ->where(fn (Builder $customer) => $customer->where('p.customer_id', 1)->orWhereNull('p.customer_id'))
                ->when($filters['program'] ?? null, fn (Builder $items, string $program) => $items->where('p.program', $program));
            if (($filters['review_status'] ?? null) && $this->schema->hasTable('pt3_preparations')) {
                $query->whereExists(fn (Builder $prep) => $prep->selectRaw('1')->from('pt3_preparations as review')
                    ->whereColumn('review.lop_id', 'l.id_lop')->where('review.review_status', $filters['review_status']));
            }
        } elseif ($category === 'pt2_untsel') {
            $query->where('p.program', Pt2Project::PROGRAM_UNTSEL);
        } else {
            $query->where(fn (Builder $program) => $program->whereNull('p.program')->orWhere('p.program', '!=', Pt2Project::PROGRAM_UNTSEL));
        }

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $like = "%{$search}%";
            $query->where(fn (Builder $matches) => $matches->where('l.id_ihld', 'like', $like)
                ->orWhere('l.lop_name', 'like', $like)->orWhere('p.project_name', 'like', $like)
                ->orWhere('p.pid', 'like', $like)->orWhere('p.pid_sap', 'like', $like)
                ->orWhere('l.sto', 'like', $like)->orWhereRaw("{$branch} LIKE ?", [$like]));
        }

        $region = $filters['region'] ?? null;
        if ($region) {
            $query->whereIn(DB::raw($branch), ProjectDashboard::REGIONS[$region]);
        }
        if ($filters['branch'] ?? null) {
            $query->whereRaw("{$branch} = ?", [$filters['branch']]);
        }
        if ($status = $filters['status_progress'] ?? null) {
            $query->where('l.status_progress', $status);
        }

        return $query;
    }

    public function selectRows(Builder $query, string $category): Builder
    {
        $pt3 = $category === 'pt3';
        $key = $this->idColumn($category);
        $branch = $this->branchColumn($pt3);
        $boq = $this->boqExists($pt3);
        $query->select("{$key} as lop_id", $pt3 ? 'l.project_id' : 'l.pt2_project_id as project_id',
            'l.id_ihld', 'l.lop_name', 'p.project_name', 'p.program', 'l.sto', 'l.batch', 'l.status_progress')
            ->selectRaw("{$branch} AS branch, CASE WHEN {$boq} THEN 1 ELSE 0 END AS has_boq");

        if ($this->schema->hasTable('lop_ihld_metadata')) {
            $query->leftJoin('lop_ihld_metadata as metadata', $pt3 ? 'metadata.lop_id' : 'metadata.pt2_lop_id', '=', $key)
                ->addSelect('metadata.status_order');
        } else {
            $query->selectRaw('NULL AS status_order');
        }

        return $query;
    }

    public function detail(string $category, int $lop): array
    {
        $item = $this->selectRows($this->query($category), $category)
            ->where($this->idColumn($category), $lop)->first();
        abort_if(! $item, 404);
        $pt3 = $category === 'pt3';
        $metadata = $this->schema->hasTables(['lop_ihld_metadata', 'ihld_locations'])
            ? LopIhldMetadata::with('location')->where($pt3 ? 'lop_id' : 'pt2_lop_id', $lop)->first()
            : null;
        $hasPreparation = $pt3 && $this->schema->hasTable('pt3_preparations')
            && DB::table('pt3_preparations')->where('lop_id', $lop)->exists();

        return compact('item', 'metadata', 'hasPreparation');
    }

    public function statusOptions(string $category): array
    {
        if ($category !== 'pt3') {
            return self::PT2_STATUSES;
        }

        return ProjectStage::active()->orderByRaw('sequence IS NULL, sequence ASC')->orderBy('label')->pluck('label', 'code')->all();
    }

    public function idColumn(string $category): string
    {
        return $category === 'pt3' ? 'l.id_lop' : 'l.id_pt2_lop';
    }

    public static function statusLabel(?string $status, array $labels): string
    {
        return $status ? ($labels[$status] ?? Str::headline($status)) : '—';
    }

    private function branchColumn(bool $pt3): string
    {
        return $pt3 ? 'UPPER(TRIM(l.branch))' : "UPPER(TRIM(COALESCE(NULLIF(TRIM(l.branch), ''), p.branch)))";
    }

    private function boqExists(bool $pt3): string
    {
        if (! $pt3) {
            return 'EXISTS (SELECT 1 FROM pt2_boq_items b WHERE b.pt2_lop_id = l.id_pt2_lop AND b.quantity_plan IS NOT NULL)';
        }

        // BOQ tanpa lop_id hanya bisa dikaitkan ke project dengan satu LOP.
        return 'EXISTS (SELECT 1 FROM boq_items b WHERE b.project_id = l.project_id AND b.quantity_plan IS NOT NULL
            AND (b.lop_id = l.id_lop OR (b.lop_id IS NULL AND NOT EXISTS (
                SELECT 1 FROM lops sibling WHERE sibling.project_id = l.project_id AND sibling.id_lop <> l.id_lop
            ))))';
    }
}
