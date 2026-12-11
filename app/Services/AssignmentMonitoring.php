<?php

namespace App\Services;

use App\Models\Pt2Project;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class AssignmentMonitoring
{
    public const CATEGORIES = ['PT 3', 'PT 2', Pt2Project::PROGRAM_UNTSEL];

    public function __construct(
        private readonly DatabaseSchemaInspector $schema,
        private readonly AdminTifAreaScope $areaScope,
    ) {}

    public function query(User $viewer): Builder
    {
        $pt3 = $this->normalizeText($this->pt3($viewer));
        $pt2 = $this->normalizeText($this->pt2($viewer));

        return DB::query()->fromSub($pt3->unionAll($pt2), 'assigned_lops');
    }

    private function pt3(User $viewer): Builder
    {
        $latest = DB::table('pro_assign')->selectRaw('project_id, MAX(id_proassign) AS assignment_id')->groupBy('project_id');
        $rows = DB::table('lops as l')->join('projects as p', 'p.id_project', '=', 'l.project_id')
            ->leftJoinSub($latest, 'latest', 'latest.project_id', '=', 'p.id_project')
            ->leftJoin('pro_assign as assignment', 'assignment.id_proassign', '=', 'latest.assignment_id');
        $mitra = 'assignment.waspang_id';
        $assigner = 'assignment.assigned_by';
        $date = 'COALESCE(assignment.updated_at, assignment.created_at)';
        if ($this->schema->hasTable('pt3_preparations')) {
            $rows->leftJoin('pt3_preparations as prep', 'prep.lop_id', '=', 'l.id_lop')
                ->where(fn (Builder $eligible) => $eligible->whereNull('prep.id')->orWhere('prep.review_status', 'assigned'));
            $mitra = 'CASE WHEN prep.id IS NULL THEN assignment.waspang_id ELSE prep.mitra_id END';
            $assigner = 'CASE WHEN prep.id IS NULL THEN assignment.assigned_by ELSE prep.assigned_by END';
            $date = "CASE WHEN prep.id IS NULL THEN {$date} ELSE prep.assigned_at END";
        }

        $this->areaScope->apply($rows, $viewer, 'l');
        $this->joinAccounts($rows, $mitra, $assigner);

        return $rows->selectRaw("l.id_lop AS lop_id, l.id_ihld, l.lop_name, p.project_name,
            'PT 3' AS category, COALESCE(NULLIF(TRIM(l.branch), ''), NULLIF(TRIM(p.branch), '')) AS branch,
            CASE WHEN l.is_golive = 1 THEN 'golive' ELSE l.status_progress END AS status_progress,
            {$date} AS assigned_at, member.name AS mitra_name, assigner.name AS assigned_by")
            ->addSelect($this->contactColumns());
    }

    private function pt2(User $viewer): Builder
    {
        $latest = DB::table('pt2_assignments')->selectRaw('pt2_lop_id, MAX(id_pt2_assignment) AS assignment_id')->groupBy('pt2_lop_id');
        $rows = DB::table('pt2_lops as l')->join('pt2_projects as p', 'p.id_pt2_project', '=', 'l.pt2_project_id')
            ->joinSub($latest, 'latest', 'latest.pt2_lop_id', '=', 'l.id_pt2_lop')
            ->join('pt2_assignments as assignment', 'assignment.id_pt2_assignment', '=', 'latest.assignment_id');
        $this->areaScope->apply($rows, $viewer, 'l', true, 'p');
        $this->joinAccounts($rows, 'assignment.teknisi_id', 'assignment.assigned_by');

        return $rows->selectRaw("l.id_pt2_lop AS lop_id, l.id_ihld, l.lop_name, p.project_name,
            CASE WHEN p.program = ? THEN ? ELSE 'PT 2' END AS category,
            COALESCE(NULLIF(TRIM(l.branch), ''), NULLIF(TRIM(p.branch), '')) AS branch,
            CASE WHEN l.is_golive = 1 THEN 'golive' ELSE l.status_progress END AS status_progress,
            COALESCE(assignment.updated_at, assignment.created_at) AS assigned_at,
            member.name AS mitra_name, assigner.name AS assigned_by",
            [Pt2Project::PROGRAM_UNTSEL, Pt2Project::PROGRAM_UNTSEL])
            ->addSelect($this->contactColumns());
    }

    private function joinAccounts(Builder $rows, string $mitra, string $assigner): void
    {
        $rows->join('users as member', fn ($join) => $join->on('member.id_user', '=', DB::raw($mitra)))
            ->whereIn('member.id_user', User::roleCode('waspang')->select('users.id_user'))
            ->leftJoin('users as assigner', fn ($join) => $join->on('assigner.id_user', '=', DB::raw($assigner)));
    }

    /** @return list<Expression> */
    private function contactColumns(): array
    {
        return [
            DB::raw($this->schema->hasColumn('users', 'phone_number') ? 'member.phone_number AS phone_number' : 'NULL AS phone_number'),
            DB::raw($this->schema->hasColumn('users', 'mitra_name') ? 'member.mitra_name AS mitra_company' : 'NULL AS mitra_company'),
        ];
    }

    private function normalizeText(Builder $rows): Builder
    {
        if (! in_array($rows->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $rows;
        }

        $normalized = $rows->newQuery()->fromSub($rows, 'source')->select('lop_id', 'assigned_at');
        foreach (['id_ihld', 'lop_name', 'project_name', 'category', 'branch', 'status_progress', 'mitra_name', 'assigned_by', 'phone_number', 'mitra_company'] as $column) {
            $normalized->selectRaw("CONVERT(`{$column}` USING utf8mb4) COLLATE utf8mb4_unicode_ci AS `{$column}`");
        }

        return $normalized;
    }
}
