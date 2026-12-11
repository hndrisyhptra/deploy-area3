<?php

namespace App\Http\Controllers;

use App\Models\IhldLocation;
use App\Models\Notification;
use Illuminate\Http\Request;
use App\Models\Pt2Assignment;
use App\Models\Pt2Lop;
use App\Models\User;
use App\Services\ProjectActivityService;
use App\Services\DatabaseSchemaInspector;
use App\Services\TelegramWebhookEventService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Pt2AssignmentController extends Controller
{
    public function inbox(Request $request, bool $untsel)
    {
        abort_unless($request->user()->role === 'waspang_tif', 403);
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'assignment' => ['nullable', Rule::in(['assigned', 'unassigned'])],
        ]);
        $search = trim($filters['search'] ?? '');
        $assignment = $filters['assignment'] ?? '';
        $category = $untsel ? 'pt2_untsel' : 'pt2';
        $metadataAvailable = app(DatabaseSchemaInspector::class)->hasTable('lop_ihld_metadata');

        $lops = $this->regionalLops($request->user())
            ->whereHas('project', fn (Builder $project) => $project->forUntsel($untsel))
            ->with(['project:id_pt2_project,project_name,program', 'assignment.teknisi:id_user,name,mitra_name'])
            ->when($metadataAvailable, fn ($query) => $query->with('ihldMetadata.location'))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('id_ihld', 'like', "{$search}%")->orWhere('lop_name', 'like', "%{$search}%")))
            ->when($assignment === 'assigned', fn (Builder $query) => $query->whereHas('assignment', fn (Builder $item) => $item->whereNotNull('teknisi_id')))
            ->when($assignment === 'unassigned', fn (Builder $query) => $query->whereDoesntHave('assignment', fn (Builder $item) => $item->whereNotNull('teknisi_id')))
            ->orderByDesc('id_pt2_lop')->simplePaginate(20)->withQueryString();
        $district = $request->user()->ihldDistrict();

        return view('admin.preparation.pt2-inbox', compact('lops', 'category', 'assignment', 'search', 'district'));
    }

    public function assignForm(Request $request, int $lop)
    {
        $item = $this->regionalLops($request->user())->with('assignment')->findOrFail($lop);
        abort_unless($item->canAssignImportedMitra(), 409);

        return view('admin.preparation.assign-form', [
            'assignUrl' => route('waspang-tif.pt2.assign', $item),
            'lopName' => $item->lop_name,
            'approvesGoDeploy' => false,
            'mitraOptions' => User::activeMitraOptions(),
        ]);
    }

    public function assignMitra(Request $request, int $lop)
    {
        $data = $request->validate(['mitra_id' => 'required|integer|min:1']);
        $actor = $request->user();
        DB::transaction(function () use ($actor, $lop, $data): void {
            $item = $this->regionalLops($actor)->with(['project', 'assignment'])->lockForUpdate()->findOrFail($lop);
            if (! $item->canAssignImportedMitra()) {
                throw ValidationException::withMessages(['mitra_id' => 'LOP sudah ditugaskan atau sudah melewati tahap penugasan awal.']);
            }
            $mitra = User::roleCode('waspang')->where('status', 'active')->lockForUpdate()->find($data['mitra_id']);
            if (! $mitra) {
                throw ValidationException::withMessages(['mitra_id' => 'Pilih akun Mitra yang aktif.']);
            }

            $item->assignment()->updateOrCreate(
                ['pt2_lop_id' => $item->getKey()],
                ['pt2_project_id' => $item->pt2_project_id, 'teknisi_id' => $mitra->getKey(), 'assigned_by' => $actor->getKey()],
            );
            $item->advanceStatusProgress('survey');

            $category = $item->project?->program === \App\Models\Pt2Project::PROGRAM_UNTSEL ? 'PT2 UNTSEL' : 'PT2';
            $message = "Anda ditugaskan untuk {$item->lop_name} ({$category}).";
            ProjectActivityService::log([
                'project_id' => $item->pt2_project_id,
                'lop_id' => $item->getKey(),
                'user_id' => $actor->getKey(),
                'target_user_id' => $mitra->getKey(),
                'activity_type' => 'assign_waspang_pt2',
                'title' => "Assign Mitra ({$category})",
                'description' => $message,
                'meta' => ['is_pt2' => true, 'id_ihld' => $item->id_ihld],
            ]);
            Notification::create([
                'user_id' => $mitra->getKey(),
                'type' => 'new_order',
                'title' => "LOP {$category} Baru Ditugaskan",
                'message' => $message,
                'redirect_url' => route('teknisi.pt2.step1', $item),
            ]);
            TelegramWebhookEventService::publishToUser($mitra, 'project_assigned', "LOP {$category} Baru Ditugaskan", $message, [
                'project_name' => $item->project?->project_name, 'lop_name' => $item->lop_name,
                'id_ihld' => $item->id_ihld, 'role_assigned_as' => 'waspang', 'is_reassign' => false, 'is_pt2' => true,
            ], ['project_id' => $item->pt2_project_id, 'lop_id' => $item->getKey()]);
        }, 3);

        return back()->with('success', 'Mitra sudah ditugaskan dan dapat membuka Survey PT2.');
    }

    private function regionalLops(User $user): Builder
    {
        $query = Pt2Lop::query();
        if (! app(DatabaseSchemaInspector::class)->hasTable('lop_ihld_metadata')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('ihldMetadata.location', fn (Builder $location) => $location->forUser($user));
    }

    // FUNGSI UNTUK ASSIGN TEKNISI PER LOP
    public function assignTeknisi(Request $request)
    {
        $request->validate([
            'pt2_project_id'   => 'required|exists:pt2_projects,id_pt2_project',
            'pt2_lop_id'       => 'required|exists:pt2_lops,id_pt2_lop',
            'assigned_user_id' => 'required|exists:users,id_user',
        ]);

        return DB::transaction(fn () => $this->storeTeknisiAssignment($request), 3);
    }

    private function storeTeknisiAssignment(Request $request)
    {
        $pt2Lop = Pt2Lop::where('pt2_project_id', $request->pt2_project_id)
            ->with('project')->lockForUpdate()->findOrFail($request->pt2_lop_id);
        $oldAssignment = Pt2Assignment::where('pt2_lop_id', $request->pt2_lop_id)->first();
        $targetUser = User::where('id_user', $request->assigned_user_id)->first();

        // Di PT 2, kita fokus menggunakan Teknisi. 
        // Namun jika role-nya dinamis, logic-nya tetap kita amankan.
        $dataToUpdate = [
            'pt2_project_id' => $request->pt2_project_id,
            'assigned_by'    => auth()->user()->id_user,
        ];
        
        if ($targetUser->role === 'teknisi') {
            $dataToUpdate['teknisi_id'] = $targetUser->id_user;
        } else {
            // Jika suatu saat PT2 butuh waspang
            $dataToUpdate['teknisi_id'] = $targetUser->id_user; 
        }

        // SIMPAN BERDASARKAN LOP_ID (Bukan Project_ID)
        Pt2Assignment::updateOrCreate(
            ['pt2_lop_id' => $request->pt2_lop_id],
            $dataToUpdate
        );

        // LOGGING (Jika ProjectActivityService mendukung ID LOP PT2)
        $roleTitle = ucfirst($targetUser->role); 
        $isReassign = ($oldAssignment && $oldAssignment->teknisi_id);

        ProjectActivityService::log([
            // Catatan: Pastikan tabel project_activities Anda bisa menerima ID string/bigint dari PT2
            'project_id' => $request->pt2_project_id,
            'lop_id' => $request->pt2_lop_id,
            'target_user_id' => $targetUser->id_user,
            'activity_type' => $isReassign ? 'reassign_'.$targetUser->role.'_pt2' : 'assign_'.$targetUser->role.'_pt2',
            'title' => $isReassign ? "Reassign {$roleTitle} (PT 2)" : "Assign {$roleTitle} (PT 2)",
            'description' => "LOP PT 2 di-assign ke {$roleTitle} " . $targetUser->name,
            'status_before' => $isReassign ? 'assigned' : 'unassigned',
            'status_after' => 'assigned',
            'meta' => [
                "old_teknisi_id" => $oldAssignment ? $oldAssignment->teknisi_id : null,
                "new_teknisi_id" => $targetUser->id_user,
                "new_teknisi_name" => $targetUser->name,
            ],
        ]);

        // Assignment pertama kali (atau reassign) -> status_progress minimal
        // "survey" (kalau masih di bawahnya, mis. baru diimport = "inisiasi").
        // Lihat Pt2Lop::advanceStatusProgress() & ANALISA_REFACTOR_PERSIAPAN.md Section BM.
        $pt2Lop->advanceStatusProgress('survey');

        // WEBHOOK EVENT: project PT2 baru di-assign -- event pribadi utk teknisi.
        $pt2Project = $pt2Lop->project;
        \App\Services\TelegramWebhookEventService::publishToUser(
            $targetUser,
            'project_assigned',
            $isReassign ? 'Project PT2 Di-assign Ulang' : 'Project PT2 Baru Ditugaskan',
            'Anda ditugaskan sebagai Teknisi untuk ' . ($pt2Project->project_name ?? '-') . ' — LOP ' . ($pt2Lop->lop_name ?? $request->pt2_lop_id) . '.',
            [
                'project_name' => $pt2Project->project_name ?? null,
                'lop_name' => $pt2Lop->lop_name ?? null,
                'role_assigned_as' => 'teknisi',
                'is_reassign' => $isReassign,
                'is_pt2' => true,
            ],
            ['project_id' => $request->pt2_project_id, 'lop_id' => $request->pt2_lop_id]
        );

        return back()->with('success', 'Assignment Teknisi ke LOP berhasil disimpan.');
    }

    // FUNGSI UNTUK REMOVE ASSIGN PER LOP
    public function removeAssign($pt2_lop_id)
    {
        $oldAssignment = Pt2Assignment::where('pt2_lop_id', $pt2_lop_id)->first();

        if (!$oldAssignment) {
            return back()->with('error', 'Data assignment tidak ditemukan.');
        }

        $pt2_project_id = $oldAssignment->pt2_project_id;

        // Hapus Assignment
        Pt2Assignment::where('pt2_lop_id', $pt2_lop_id)->delete();

        // Logging Hapus Teknisi
        if ($oldAssignment->teknisi_id) {
            ProjectActivityService::log([
                'project_id' => $pt2_project_id,
                'lop_id' => $pt2_lop_id,
                'target_user_id' => $oldAssignment->teknisi_id,
                'activity_type' => 'remove_teknisi_assignment_pt2',
                'title' => 'Assignment Teknisi Dihapus (PT 2)',
                'description' => 'Assignment Teknisi dihapus dari LOP PT 2.',
                'status_before' => 'assigned',
                'status_after' => 'unassigned',
                'meta' => ['old_teknisi_id' => $oldAssignment->teknisi_id],
            ]);
        }

        return back()->with('success', 'Assignment Teknisi berhasil dihapus dari LOP.');
    }
}
