<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\LopGoliveSubmission;
use App\Models\Pt3Preparation;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class MasterDataCleanup
{
    private const FI_OGP_FILES = ['capture_valins_path', 'capture_valins_paths', 'abd_valid4_path',
        'abd_valid4_paths', 'kml_path', 'kml_paths', 'mancore_path', 'mancore_paths'];

    private const CLOSING_FILES = ['request_path', 'appointment_path', 'ct_path', 'ut_path', 'lact_path', 'rekon_path'];

    private readonly string $lopTable;
    private readonly string $lopKey;
    private readonly string $projectKey;
    private readonly bool $soleLop;

    private array $files = [];

    public function __construct(
        private readonly DatabaseSchemaInspector $schema,
        private readonly bool $pt3,
        private readonly int $lopId,
        private readonly int $projectId,
    ) {
        $this->lopTable = $pt3 ? 'lops' : 'pt2_lops';
        $this->lopKey = $pt3 ? 'id_lop' : 'id_pt2_lop';
        $this->projectKey = $pt3 ? 'project_id' : 'pt2_project_id';
        $this->soleLop = $projectId > 0 && ! DB::table($this->lopTable)->where($this->projectKey, $projectId)
            ->where($this->lopKey, '!=', $lopId)->exists();
    }

    public function boq(): Builder
    {
        return $this->pt3
            ? $this->regularRows('boq_items')
            : DB::table('pt2_boq_items')->where('pt2_lop_id', $this->lopId);
    }

    public function hasEvidence(object $lop): bool
    {
        $rows = $this->pt3 ? $this->regularRows('evidences', true) : $this->linked('pt2_evidences', 'pt2_lop_id', $this->lopId);
        if ($rows?->exists() || ! empty($lop->golive_evidence_path) || ! empty($lop->capture_ihld_path)) {
            return true;
        }

        return $this->pt3 && (
            $this->linked('lop_golive_verifications', 'lop_id', $this->lopId)?->exists()
            || $this->hasFiles($this->linked('lop_golive_submissions', 'lop_id', $this->lopId), self::FI_OGP_FILES)
            || $this->hasFiles($this->regularRows('project_issues', true), ['photo_path', 'photo_paths'])
            || ($this->soleLop && $this->hasFiles($this->linked('site_survey_points', 'site_survey_id',
                $this->linked('site_surveys', 'project_id', $this->projectId)?->pluck('id_site_surveys')->all() ?? []), ['photo_path']))
        );
    }

    public function deleteBoqItemDependencies(int $itemId): void
    {
        $evidence = $this->regularRows('evidences');
        if ($evidence && $this->schema->hasColumn('evidences', 'boq_item_id')) {
            $this->deleteEvidence($evidence->where('boq_item_id', $itemId));
        }

        $surveyItems = $this->linked('boq_survey_round_items', 'boq_item_id', $itemId);
        if ($surveyItems && $this->schema->hasColumn('boq_survey_round_items', 'boq_survey_round_id')) {
            // Satu ronde menyimpan total dan deviasi dari seluruh snapshot BOQ.
            $roundIds = $surveyItems->pluck('boq_survey_round_id')->all();
            $rounds = $this->linked('boq_survey_rounds', 'lop_id', $this->lopId);
            if ($rounds) {
                $rounds->whereIntegerInRaw('id', $roundIds);
                $this->deleteRows($this->linked('boq_survey_round_items', 'boq_survey_round_id', $rounds->pluck('id')->all()));
                $rounds->delete();
            }
        }
        $this->deleteRows($surveyItems);
    }

    public function deleteWork(): void
    {
        $lopKey = $this->pt3 ? 'lop_id' : 'pt2_lop_id';
        $this->deleteRows($this->linked('lop_closings', $lopKey, $this->lopId), self::CLOSING_FILES, 'local');
        $events = $this->webhookEvents();
        $notifications = $this->pt3 && $this->soleLop
            ? $this->linked('notifications', 'project_id', $this->projectId)?->where(function (Builder $rows): void {
                $rows->whereNull('redirect_url')->orWhere(function (Builder $url): void {
                    $url->where('redirect_url', 'not like', '%/teknisi/pt2/%')
                        ->where('redirect_url', 'not like', '%/waspang-tif/pt2/%');
                });
            })
            : null;
        $this->deletePushMessages($events, $notifications);
        $this->deleteRows($events);
        $this->deleteRows($notifications);

        if (! $this->pt3) {
            $this->deleteRows($this->linked('pt2_evidences', $lopKey, $this->lopId), ['file_path']);
            foreach (['surveys_pt2', 'mancores_pt2', 'dismantles_pt2', 'pt2_assignments'] as $table) {
                $this->deleteRows($this->linked($table, $lopKey, $this->lopId));
            }
            foreach (['lact_generates', 'baut_generates'] as $table) {
                $this->deleteRows($this->linked($table, $lopKey, $this->lopId), ['generated_file_path']);
            }
            $this->deleteRows($this->activityForCategory($this->regularRows('project_activity_logs')));

            return;
        }

        $rounds = $this->linked('boq_survey_rounds', $lopKey, $this->lopId);
        $this->deleteRows($this->linked('boq_survey_round_items', 'boq_survey_round_id', $rounds?->pluck('id')->all() ?? []));
        $this->deleteRows($rounds);

        $this->deleteRows($this->linked('pt3_closing_documents', $lopKey, $this->lopId),
            ['generated_path', 'baut_source_path', 'photos', 'generated_photos'], 'local');
        $this->deleteRows($this->linked('lop_golive_submissions', $lopKey, $this->lopId), self::FI_OGP_FILES);
        $this->deleteRows($this->linked('lop_golive_verifications', $lopKey, $this->lopId), ['capture_uim_path', 'capture_ihld_path']);
        $this->deleteEvidence($this->regularRows('evidences'));
        $this->deleteRows($this->regularRows('project_issues'), ['photo_path', 'photo_paths']);
        foreach (['lop_measurement_checks', 'lop_kronologis'] as $table) {
            $this->deleteRows($this->linked($table, $lopKey, $this->lopId));
        }
        $this->deleteRows($this->activityForCategory($this->regularRows('project_activity_logs'))
            ?->whereNotIn('activity_type', ['survey_admin_kml_uploaded', 'survey_admin_kml_archived']), ['meta']);

        if ($this->soleLop) {
            foreach (['pro_assign', 'dismantles'] as $table) {
                $this->deleteRows($this->linked($table, 'project_id', $this->projectId));
            }
            $this->deleteSiteSurveys();
        }
    }

    private function deleteSiteSurveys(): void
    {
        $surveys = $this->linked('site_surveys', 'project_id', $this->projectId);
        $surveyIds = $surveys?->pluck('id_site_surveys')->all() ?? [];
        $this->deleteRows($this->linked('site_survey_points', 'site_survey_id', $surveyIds), ['photo_path']);
        $this->deleteRows($this->linked('site_survey_routes', 'site_survey_id', $surveyIds));
        $this->deleteRows($this->linked('gis_cad_exports', 'site_survey_id', $surveyIds),
            ['uploaded_file_path', 'dataset_path', 'dxf_path', 'bom_path'], 'disk');
        $this->deleteRows($surveys, ['kml_path']);
    }

    private function webhookEvents(): ?Builder
    {
        $events = $this->regularRows('telegram_webhook_events');
        if (! $events || ! $this->schema->hasColumn('telegram_webhook_events', 'payload')) {
            return null;
        }
        return $events->where(function (Builder $types): void {
            if ($this->pt3) {
                $types->where('payload->flow', 'PT3')->orWhere('payload->is_pt2', false)
                    ->orWhere(function (Builder $legacy): void {
                        $legacy->whereNull('payload->flow')->whereNull('payload->is_pt2')
                            ->whereIn('event_type', ['project_assigned', 'evidence_rejected']);
                    });
            } else {
                $types->where('payload->flow', 'PT2')->orWhere('payload->is_pt2', true);
            }
        });
    }

    private function deletePushMessages(?Builder $events, ?Builder $notifications): void
    {
        if (! $this->schema->hasColumn('push_messages', 'lop_type')) {
            return;
        }

        $messages = DB::table('push_messages')->where(function (Builder $scope) use ($events, $notifications): void {
            $scope->where(fn (Builder $lop) => $lop->where('lop_type', $this->pt3 ? 'pt3' : 'pt2')
                ->where('lop_id', $this->lopId));
            if ($events) {
                $scope->orWhereIn('payload->webhook_event_id', (clone $events)->select('id_tele_webhook'));
            }
            if ($notifications) {
                $scope->orWhereIn('payload->notification_id', (clone $notifications)->select('id_notification'));
            }
        });
        $ids = (clone $messages)->lockForUpdate()->pluck('id')->all();
        $this->deleteRows($this->linked('push_deliveries', 'push_message_id', $ids));
        $this->deleteRows($this->linked('push_messages', 'id', $ids));
    }

    public function deleteIdentity(object $lop, ?Pt3Preparation $preparation): void
    {
        $this->collectFiles('public', $lop->golive_evidence_path ?? null);
        $this->collectFiles('public', $lop->capture_ihld_path ?? null);
        if ($this->pt3) {
            if ($preparation) {
                $this->deleteRows($this->linked('pt3_preparation_documents', 'preparation_id', $preparation->getKey()), ['path'], 'local');
                $preparation->delete();
            }
            $this->deleteRows($this->linked('lop_stage_histories', 'lop_id', $this->lopId));
            $this->deleteRows($this->linked('archived_duplicate_ihld_lops', 'active_lop_id', $this->lopId));
            $this->deleteRows($this->activityForCategory($this->regularRows('project_activity_logs')), ['meta']);
            if ($this->soleLop) {
                $this->deleteRows($this->linked('gis_cad_exports', 'project_id', $this->projectId),
                    ['uploaded_file_path', 'dataset_path', 'dxf_path', 'bom_path'], 'disk');
                $this->clearProjectFiles(true);
            }
        }
        $this->deleteRows($this->linked('lop_ihld_metadata', $this->pt3 ? 'lop_id' : 'pt2_lop_id', $this->lopId));
        DB::table($this->lopTable)->where($this->lopKey, $this->lopId)->delete();
    }

    public function resetLop(object $row, ?Pt3Preparation $preparation, User $actor): void
    {
        $this->collectFiles('public', $row->golive_evidence_path ?? null);
        $lop = (new Lop)->newFromBuilder((array) $row);
        $lop->forceFill($this->existingColumns('lops', [
            'is_golive' => false, 'sdi_approval_status' => 'pending', 'golive_at' => null, 'golive_evidence_path' => null,
            'status_progress_before_hold' => null, 'survey_deviation_percent' => null, 'survey_redesign_required' => false,
            'perizinan_completed_at' => null,
        ]))->save();
        $lop->advanceStage('inisiasi', $actor->getKey(), 'Seluruh BOQ Plan dihapus dari master data.');
        if ($this->soleLop) {
            $this->clearProjectFiles(false);
        }
        $preparation?->forceFill($this->existingColumns('pt3_preparations', [
            'review_status' => 'draft', 'reviewed_by' => null, 'review_note' => null, 'reviewed_document_id' => null,
            'submitted_at' => null, 'reviewed_at' => null, 'assigned_by' => null, 'assigned_at' => null,
            'mitra_id' => null, 'labeling_item_ids' => null,
        ]))->save();
    }

    private function deleteEvidence(?Builder $query): void
    {
        if (! $query) {
            return;
        }
        $evidenceIds = (clone $query)->lockForUpdate()->pluck('id_evidence')->all();
        foreach (['approvals', 'measurements', 'evidence_revision_histories', 'lop_measurement_checks'] as $table) {
            $this->deleteRows($this->linked($table, 'evidence_id', $evidenceIds));
        }
        $this->deleteRows($this->activityForCategory($this->linked('project_activity_logs', 'evidence_id', $evidenceIds)
            ?->where('project_id', $this->projectId)), ['meta']);
        $this->deleteRows($this->linked('evidence_files', 'evidence_id', $evidenceIds), ['file_path', 'path']);
        $this->deleteRows($query, ['file_path']);
    }

    private function activityForCategory(?Builder $rows): ?Builder
    {
        return $rows?->where(function (Builder $category): void {
            $hasMeta = $this->schema->hasColumn('project_activity_logs', 'meta');
            if ($this->pt3) {
                $category->where('activity_type', 'not like', '%pt2%');
                if ($hasMeta) {
                    $category->where(fn (Builder $meta) => $meta->whereNull('meta->is_pt2')->orWhere('meta->is_pt2', false));
                }
            } else {
                $category->where('activity_type', 'like', '%pt2%');
                if ($hasMeta) {
                    $category->orWhere('meta->is_pt2', true);
                }
            }
        });
    }

    private function regularRows(string $table, bool $protectAmbiguous = false): ?Builder
    {
        if (! $this->schema->hasColumn($table, 'project_id')) {
            return null;
        }
        $rows = DB::table($table)->where('project_id', $this->projectId);
        if (! $this->schema->hasColumn($table, 'lop_id')) {
            return $this->soleLop || $protectAmbiguous ? $rows : $rows->whereRaw('1 = 0');
        }

        return $rows->where(function (Builder $scope) use ($table, $protectAmbiguous): void {
            $scope->where('lop_id', $this->lopId);
            if ($this->soleLop || ($protectAmbiguous && $table !== 'evidences')) {
                $scope->orWhereNull('lop_id');
            } elseif ($table === 'evidences') {
                $references = [];
                foreach (['boq_item_id' => ['boq_items', 'id_boq'], 'lop_kronologi_id' => ['lop_kronologis', 'id']] as $key => [$parent, $id]) {
                    if ($this->schema->hasColumn($table, $key) && $this->schema->hasColumn($parent, 'lop_id')) {
                        $references[$key] = DB::table($parent)->where('project_id', $this->projectId)->whereNotNull('lop_id')->select($id);
                    }
                }
                foreach ($references as $key => $reference) {
                    $scope->orWhere(fn (Builder $legacy) => $legacy->whereNull('lop_id')
                        ->whereIn($key, (clone $reference)->where('lop_id', $this->lopId)));
                }
                if ($protectAmbiguous) {
                    $scope->orWhere(function (Builder $legacy) use ($references): void {
                        $legacy->whereNull('lop_id');
                        foreach ($references as $key => $reference) {
                            $legacy->where(fn (Builder $missing) => $missing->whereNull($key)->orWhereNotIn($key, $reference));
                        }
                    });
                }
            }
        });
    }

    private function linked(string $table, string $key, int|array $ids): ?Builder
    {
        if ($ids === [] || ! $this->schema->hasColumn($table, $key)) {
            return null;
        }

        return DB::table($table)->whereIntegerInRaw($key, (array) $ids);
    }

    private function hasFiles(?Builder $query, array $columns): bool
    {
        if (! $query) {
            return false;
        }
        foreach ($columns as $column) {
            if ($this->schema->hasColumn($query->from, $column)
                && (clone $query)->whereNotIn($column, ['', '[]', 'null'])->exists()) {
                return true;
            }
        }

        return false;
    }

    private function clearProjectFiles(bool $includeKml): void
    {
        $project = DB::table('projects')->where('id_project', $this->projectId);
        $values = [
            'golive_evidence_path' => null,
            'is_golive' => false, 'golive_at' => null, 'sdi_approval_status' => 'pending',
        ];
        if ($includeKml) {
            $values += ['kml_file' => null, 'kml_lat' => null, 'kml_lng' => null];
        }
        $changes = $this->existingColumns('projects', $values);
        foreach (['kml_file', 'golive_evidence_path'] as $column) {
            if (array_key_exists($column, $changes)) {
                $this->collectFiles('public', (clone $project)->value($column));
            }
        }
        if ($changes !== []) {
            $project->update($changes);
        }
    }

    private function existingColumns(string $table, array $values): array
    {
        return array_filter($values, fn (string $column) => $this->schema->hasColumn($table, $column), ARRAY_FILTER_USE_KEY);
    }

    private function deleteRows(?Builder $query, array $fileColumns = [], string $disk = 'public'): void
    {
        if ($query === null) {
            return;
        }
        $columns = array_values(array_filter($fileColumns, fn ($column) => $this->schema->hasColumn($query->from, $column)));
        if ($columns !== []) {
            foreach ((clone $query)->lockForUpdate()->get($disk === 'disk' ? [...$columns, 'disk'] : $columns) as $row) {
                foreach ($columns as $column) {
                    $this->collectFiles($disk === 'disk' ? $row->disk : $disk, $row->{$column});
                }
            }
        }
        $query->delete();
    }

    private function collectFiles(string $disk, ?string $value): void
    {
        if (! $value || ! in_array($disk, ['public', 'local'], true)) {
            return;
        }
        $json = json_decode($value, true);
        if (is_array($json)) {
            array_walk_recursive($json, function ($entry, $key) use ($disk): void {
                if (is_string($entry) && (is_int($key) || in_array($key, ['path', 'file_path', 'previous_file_path', 'kml_path'], true))) {
                    $this->collectFiles($disk, $entry);
                }
            });

            return;
        }
        if (preg_match('#^(evidences|kml|site-surveys|closing|pt3-preparation|documents|baut|lact|gis-cad|issues|project_issues)/[^\\\\:]+$#D', $value)
            && ! in_array('..', explode('/', $value), true)) {
            $disk = $disk === 'public' ? LopGoliveSubmission::documentDisk($value) : $disk;
            $this->files[$disk][$value] = true;
        }
    }

    public function removeFilesAfterCommit(): void
    {
        if ($this->files === []) {
            return;
        }
        DB::afterCommit(function (): void {
            foreach ($this->files as $disk => $paths) {
                foreach (array_keys($paths) as $path) {
                    try {
                        if ($disk === 'public' && $this->stillReferenced($path)) {
                            continue;
                        }
                        if (! Storage::disk($disk)->delete($path)) {
                            Log::warning('Berkas dari hard delete gagal dihapus.', ['disk' => $disk, 'path' => $path]);
                        }
                    } catch (Throwable $error) {
                        report($error);
                    }
                }
            }
        });
    }

    private function stillReferenced(string $path): bool
    {
        foreach (['evidences' => ['file_path'], 'pt2_evidences' => ['file_path'], 'projects' => ['kml_file', 'golive_evidence_path'],
            'lops' => ['golive_evidence_path'], 'pt2_lops' => ['golive_evidence_path', 'capture_ihld_path']] as $table => $columns) {
            foreach ($columns as $column) {
                if ($this->schema->hasColumn($table, $column) && DB::table($table)->where($column, $path)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
