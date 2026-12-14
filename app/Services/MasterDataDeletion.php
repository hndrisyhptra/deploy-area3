<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\Pt3Preparation;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class MasterDataDeletion
{
    public const ROLES = ['admin', 'superadmin', 'super_tif', 'admin_tif'];

    private const USED_DATA = 'Data tidak dapat dihapus karena sudah terkait dengan penugasan, dokumen, eviden, atau riwayat pekerjaan.';

    public function __construct(
        private IhldData $ihld,
        private AdminTifAreaScope $locations,
        private DatabaseSchemaInspector $schema,
    ) {}

    public function deleteIhld(User $actor, string $category, int $lopId): void
    {
        DB::transaction(function () use ($actor, $category, $lopId): void {
            $pt3 = $category === 'pt3';
            $preparation = $pt3 ? $this->lockPreparation($lopId) : null;
            $lop = $this->ihld->query($category, user: $actor)
                ->where($this->ihld->idColumn($category), $lopId)->lockForUpdate()
                ->first($pt3 ? ['l.*', 'p.kml_file as active_kml'] : ['l.*']);
            abort_unless($lop, 404);

            $this->requireUnused(
                $lop->status_progress === 'inisiasi' && ! $lop->is_golive
                && in_array($lop->sdi_approval_status, [null, '', 'pending'], true),
                'ID IHLD hanya bisa dihapus saat LOP masih Inisiasi dan belum menjalani verifikasi.'
            );

            $foreignKey = $pt3 ? 'lop_id' : 'pt2_lop_id';
            $relatedTables = $pt3
                ? ['lop_closings', 'pt3_closing_documents', 'lop_golive_submissions', 'lop_golive_verifications',
                    'lop_kronologis', 'lop_measurement_checks', 'boq_survey_rounds', 'project_issues']
                : ['pt2_assignments', 'pt2_evidences', 'surveys_pt2', 'dismantles_pt2', 'mancores_pt2',
                    'baut_generates', 'lact_generates', 'lop_closings'];
            foreach ($relatedTables as $table) {
                $this->requireUnused(! $this->hasRecord($table, $foreignKey, $lopId));
            }

            if ($pt3) {
                $this->requireUnused(! $lop->active_kml && ! $this->hasKmlHistory((int) $lop->project_id, $lopId));
                $this->requireUnused(! $preparation || ($preparation->review_status === 'draft'
                    && ! $preparation->mitra_id && ! $preparation->assigned_at && ! $preparation->go_deploy_started_at
                    && ! $preparation->documents()->exists()));
                $this->requireUnused(! $this->hasRecord('archived_duplicate_ihld_lops', 'active_lop_id', $lopId));
                $histories = DB::table('lop_stage_histories')->where('lop_id', $lopId);
                $this->requireUnused(! (clone $histories)->where('stage_code', '!=', 'inisiasi')->exists());

                $this->assertNoRegularFieldWork((int) $lop->project_id, $lopId);
                $this->deletePlanRows($this->regularPlan($lopId, (int) $lop->project_id));
                $preparation?->delete();
                $histories->delete();
            } else {
                $items = DB::table('pt2_boq_items')->where('pt2_lop_id', $lopId)->where('pt2_project_id', $lop->pt2_project_id);
                $this->requireUnused(! (clone $items)->where('quantity_actual', '!=', 0)->exists());
                $itemIds = (clone $items)->pluck('id_pt2_boq')->all();
                if ($itemIds !== []) {
                    $this->requireUnused(! $this->hasRecord('pt2_evidences', 'pt2_boq_id', $itemIds));
                }
                $items->delete();
            }

            if ($this->schema->hasTable('lop_ihld_metadata')) {
                DB::table('lop_ihld_metadata')->where($foreignKey, $lopId)->delete();
            }
            DB::table($pt3 ? 'lops' : 'pt2_lops')->where($pt3 ? 'id_lop' : 'id_pt2_lop', $lopId)->delete();
        }, 3);

        Log::info('Data ID IHLD dihapus dari master data.', ['category' => $category, 'lop_id' => $lopId, 'user_id' => $actor->getKey()]);
    }

    public function deleteBoq(User $actor, int $lopId, ?int $itemId): int
    {
        $count = DB::transaction(function () use ($actor, $lopId, $itemId): int {
            $preparation = $this->lockPreparation($lopId);
            $query = Lop::query()->from('lops as l')->join('projects as p', 'p.id_project', '=', 'l.project_id')
                ->where('l.id_lop', $lopId)
                ->when($actor->role === 'admin_tif', fn ($items) => $items->where('p.customer_id', 1));
            $this->locations->apply($query, $actor, 'l');
            $lop = $query->lockForUpdate()->firstOrFail(['l.*']);

            $this->requireUnused(! $lop->is_golive && in_array($lop->sdi_approval_status, [null, '', 'pending'], true)
                && in_array($lop->status_progress, ['inisiasi', Pt3PreparationWorkflow::VERIFICATION_STAGE], true)
                && (! $preparation || (in_array($preparation->review_status, ['draft', 'pending', 'returned'], true)
                    && ! $preparation->mitra_id && ! $preparation->assigned_at)),
                'BOQ Plan hanya bisa dihapus sebelum Go Deploy disetujui dan sebelum LOP ditugaskan.'
            );

            $this->assertNoRegularFieldWork((int) $lop->project_id, $lopId);
            $items = $this->regularPlan($lopId, (int) $lop->project_id)
                ->when($itemId !== null, fn (Builder $items) => $items->where('id_boq', $itemId));
            $count = $this->deletePlanRows($items);
            abort_if($itemId !== null && $count === 0, 404);

            if ($count > 0 && $lop->status_progress === Pt3PreparationWorkflow::VERIFICATION_STAGE
                && ! Lop::query()->whereKey($lopId)->boqPlanReady()->exists()) {
                $preparation?->update(['review_status' => 'draft']);
                $lop->advanceStage('inisiasi', $actor->getKey(), 'BOQ Plan dihapus dari master data.');
            }

            return $count;
        }, 3);

        if ($count > 0) {
            Log::info('Item BOQ Plan dihapus dari master data.', ['lop_id' => $lopId, 'item_id' => $itemId, 'item_count' => $count, 'user_id' => $actor->getKey()]);
        }

        return $count;
    }

    private function lockPreparation(int $lopId): ?Pt3Preparation
    {
        // Ikuti urutan penguncian verifikasi Go Deploy dan penugasan Mitra.
        return $this->schema->hasTable('pt3_preparations')
            ? Pt3Preparation::where('lop_id', $lopId)->lockForUpdate()->first()
            : null;
    }

    private function assertNoRegularFieldWork(int $projectId, int $lopId): void
    {
        foreach (['pro_assign', 'evidences', 'site_surveys'] as $table) {
            if (! $this->schema->hasColumn($table, 'project_id')) {
                continue;
            }
            $query = DB::table($table)->where('project_id', $projectId);
            if ($this->schema->hasColumn($table, 'lop_id')) {
                $query->where(fn (Builder $items) => $items->where('lop_id', $lopId)->orWhereNull('lop_id'));
            }
            $this->requireUnused(! $query->exists());
        }
    }

    private function regularPlan(int $lopId, int $projectId): Builder
    {
        return DB::table('boq_items')->where('lop_id', $lopId)->where('project_id', $projectId);
    }

    private function deletePlanRows(Builder $items): int
    {
        $ids = (clone $items)->lockForUpdate()->pluck('id_boq');
        if ($ids->isEmpty()) {
            return 0;
        }

        $hasSurveyVolume = $this->schema->hasColumn('boq_items', 'quantity_survey');
        $used = (clone $items)->where(fn (Builder $rows) => $rows->where('quantity_actual', '!=', 0)
            ->when($hasSurveyVolume, fn (Builder $survey) => $survey->orWhereNotNull('quantity_survey')));
        $this->requireUnused(! $used->exists());
        foreach (['evidences', 'boq_survey_round_items'] as $table) {
            $this->requireUnused(! $this->hasRecord($table, 'boq_item_id', $ids->all()));
        }

        return $items->whereIntegerInRaw('id_boq', $ids)->delete();
    }

    private function hasRecord(string $table, string $key, int|array $ids): bool
    {
        return $this->schema->hasColumn($table, $key)
            && DB::table($table)->whereIntegerInRaw($key, (array) $ids)->exists();
    }

    private function hasKmlHistory(int $projectId, int $lopId): bool
    {
        return $this->schema->hasTable('project_activity_logs')
            && DB::table('project_activity_logs')->where('project_id', $projectId)
                ->where(fn (Builder $items) => $items->where('lop_id', $lopId)->orWhereNull('lop_id'))
                ->whereIn('activity_type', ['survey_admin_kml_uploaded', 'survey_admin_kml_archived'])->exists();
    }

    private function requireUnused(bool $allowed, string $message = self::USED_DATA): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages(['delete' => $message]);
        }
    }
}
