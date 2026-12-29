<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\Pt3Preparation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class MasterDataDeletion
{
    public const ROLES = ['superadmin', 'admin_tif'];

    public function __construct(
        private IhldData $ihld,
        private AdminTifAreaScope $locations,
        private DatabaseSchemaInspector $schema,
    ) {}

    public function deleteIhld(User $actor, string $category, int $lopId): void
    {
        abort_unless(in_array($actor->role, self::ROLES, true), 403);
        DB::transaction(function () use ($actor, $category, $lopId): void {
            $pt3 = $category === 'pt3';
            $preparation = $pt3 ? $this->lockPreparation($lopId) : null;
            $lop = $this->ihld->query($category, user: $actor)
                ->where($this->ihld->idColumn($category), $lopId)->lockForUpdate()->first(['l.*']);
            abort_unless($lop, 404);

            $cleanup = $this->cleanup($pt3, $lopId, (int) ($pt3 ? $lop->project_id : $lop->pt2_project_id));
            $this->requirePermission($actor, $cleanup, $lop);
            $cleanup->deleteWork();
            $cleanup->boq()->delete();
            $cleanup->deleteIdentity($lop, $preparation);
            $cleanup->removeFilesAfterCommit();
        }, 3);

        Log::info('ID IHLD dan data terkait dihapus permanen.', ['category' => $category, 'lop_id' => $lopId, 'user_id' => $actor->getKey()]);
    }

    public function deleteBoq(User $actor, int $lopId, ?int $itemId): int
    {
        abort_unless(in_array($actor->role, self::ROLES, true), 403);
        $count = DB::transaction(function () use ($actor, $lopId, $itemId): int {
            $preparation = $this->lockPreparation($lopId);
            $query = DB::table('lops as l')->join('projects as p', 'p.id_project', '=', 'l.project_id')
                ->where('l.id_lop', $lopId)
                ->when($actor->role === 'admin_tif', fn ($items) => $items->where('p.customer_id', 1));
            $this->locations->apply($query, $actor, 'l');
            $row = $query->lockForUpdate()->first(['l.*']);
            abort_unless($row, 404);

            $cleanup = $this->cleanup(true, $lopId, (int) $row->project_id);
            $all = $cleanup->boq();
            $items = (clone $all)->when($itemId !== null, fn ($query) => $query->where('id_boq', $itemId));
            $itemIds = (clone $items)->lockForUpdate()->pluck('id_boq')->all();
            abort_if($itemId !== null && $itemIds === [], 404);
            if ($itemIds === []) {
                return 0;
            }

            $this->requirePermission($actor, $cleanup, $row);
            $fullReset = $itemId === null || ! (clone $all)->where('id_boq', '!=', $itemId)->exists();
            if ($fullReset) {
                $cleanup->deleteWork();
            } else {
                $cleanup->deleteBoqItemDependencies($itemId);
            }
            $count = $items->delete();

            if ($fullReset) {
                $cleanup->resetLop($row, $preparation, $actor);
            } else {
                $labelingIds = $preparation?->labeling_item_ids;
                if (is_array($labelingIds) && in_array($itemId, array_map('intval', $labelingIds), true)) {
                    $remaining = array_values(array_filter($labelingIds, fn ($id) => (int) $id !== $itemId));
                    $preparation->update(['labeling_item_ids' => $remaining === [] ? null : $remaining]);
                }
                if ($row->status_progress === Pt3PreparationWorkflow::VERIFICATION_STAGE
                    && ! Lop::query()->whereKey($lopId)->boqPlanReady()->exists()) {
                    $preparation?->update(['review_status' => 'draft']);
                    (new Lop)->newFromBuilder((array) $row)->advanceStage('inisiasi', $actor->getKey(), 'BOQ Plan dihapus dari master data.');
                }
            }

            $cleanup->removeFilesAfterCommit();

            return $count;
        }, 3);

        if ($count > 0) {
            Log::info('Item BOQ Plan dihapus permanen.', ['lop_id' => $lopId, 'item_id' => $itemId, 'item_count' => $count, 'user_id' => $actor->getKey()]);
        }

        return $count;
    }

    private function cleanup(bool $pt3, int $lopId, int $projectId): MasterDataCleanup
    {
        return new MasterDataCleanup($this->schema, $pt3, $lopId, $projectId);
    }

    private function requirePermission(User $actor, MasterDataCleanup $cleanup, object $lop): void
    {
        if ($actor->role === 'admin_tif' && $cleanup->hasEvidence($lop)) {
            throw ValidationException::withMessages([
                'delete' => 'Data tidak dapat dihapus oleh Admin TIF karena LOP sudah memiliki eviden.',
            ]);
        }
    }

    private function lockPreparation(int $lopId): ?Pt3Preparation
    {
        // Urutan penguncian sama dengan Verifikasi Go Deploy dan penugasan Mitra.
        return $this->schema->hasTable('pt3_preparations')
            ? Pt3Preparation::where('lop_id', $lopId)->lockForUpdate()->first()
            : null;
    }
}
