<?php

namespace App\Http\Controllers;

use App\Models\Lop;
use App\Models\BoqSurveyRound;
use App\Models\ProjectActivityLog;
use App\Models\Pt3Preparation;
use App\Models\User;
use App\Services\AdminTifAreaScope;
use App\Services\DatabaseSchemaInspector;
use App\Services\Imports\IhldWorkbook;
use App\Services\LopSla;
use App\Services\ProjectKml;
use App\Services\Pt3PreparationWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class Pt3PreparationController extends Controller
{
    public function __construct(private Pt3PreparationWorkflow $workflow) {}

    public function index(Request $request)
    {
        $reviewer = $request->user()->role === 'waspang_tif';
        if ($reviewer && in_array($request->query('category'), ['pt2', 'pt2_untsel'], true)) {
            return app(Pt2AssignmentController::class)->inbox($request, $request->query('category') === 'pt2_untsel');
        }
        $osp = $request->routeIs('pt3.preparation.osp');
        $statuses = array_keys(Pt3Preparation::STATUSES);
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in($statuses)],
        ]);
        if (! $reviewer && ! $osp) {
            return redirect()->route('admin.data-ihld', array_filter([
                'category' => 'pt3',
                'search' => $validated['search'] ?? null,
                'review_status' => $validated['status'] ?? null,
            ]));
        }
        $metadataAvailable = app(DatabaseSchemaInspector::class)->hasTable('lop_ihld_metadata');
        $search = trim($validated['search'] ?? '');
        $status = $validated['status'] ?? null;

        $preparations = Pt3Preparation::query()
            ->when(in_array($request->user()->role, ['admin_tif', 'superadmin'], true), fn ($query) => $query->whereHas('lop',
                fn ($lop) => app(AdminTifAreaScope::class)->apply($lop, $request->user())))
            ->when($reviewer, fn ($query) => $query->forDistrict($request->user())
                ->whereIn('review_status', ['pending', 'returned', 'verified', 'assigned']))
            ->when($status, fn ($query) => $query->where('review_status', $status))
            ->when($osp, fn ($query) => $query->whereHas('lop', fn ($lop) => $lop->where('program_sap', 'OSP')))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('ihld_key', 'like', Pt3Preparation::districtKey($search).'%')
                        ->orWhereHas('lop', fn ($lop) => $lop->where('lop_name', 'like', "%{$search}%"));
                });
            })
            ->with(['lop' => fn ($lop) => $lop
                ->select(['id_lop', 'project_id', 'id_ihld', 'lop_name', 'branch', 'status_progress', 'is_golive', 'golive_at', 'package_id', 'program_sap'])
                ->selectRaw('CASE WHEN '.Lop::boqPlanReadySql().' THEN 1 ELSE 0 END AS boq_plan_ready')
                ->when($reviewer, fn ($query) => $query->with('project:id_project,kml_file'))])
            ->when($metadataAvailable, fn ($query) => $query->with('ihldMetadata:lop_id,status_order'))
            ->when($reviewer, fn ($query) => $query->with('mitra:id_user,name,mitra_name'))
            ->latest('id')->simplePaginate(20)->withQueryString();

        $locationLabel = $reviewer ? app(AdminTifAreaScope::class)->label($request->user()) : null;
        $goDeploySlas = $preparations->getCollection()->mapWithKeys(fn (Pt3Preparation $item): array => [
            $item->getKey() => LopSla::goDeploy($item->go_deploy_started_at, $item->lop),
        ]);

        return view('admin.preparation.index', compact('preparations', 'reviewer', 'osp', 'statuses', 'status', 'search',
            'metadataAvailable', 'locationLabel', 'goDeploySlas'));
    }

    public function importIndex()
    {
        return redirect()->route('admin.import.pid', ['project_type' => 'internal']);
    }

    public function show(Request $request, int $lop)
    {
        $preparation = $this->find($request, $lop);
        $preparation->load(['lop.package', 'lop.project:id_project,kml_file', 'mitra:id_user,name,mitra_name']);
        $boqReady = Lop::whereKey($lop)->boqPlanReady()->exists();
        $documents = $preparation->documents()->latest('id')->simplePaginate(15)->withQueryString();
        $categories = $preparation->documents()->distinct()->pluck('category');
        $history = ProjectActivityLog::query()->where('lop_id', $lop)
            ->whereIn('activity_type', ['pt3_go_deploy_requested', 'pt3_go_deploy_verified', 'pt3_go_deploy_returned',
                'pt3_mitra_assigned', 'pt3_mitra_reassigned', 'pt3_mitra_assignment_reset'])
            ->latest('id_project_activity')->limit(10)
            ->get(['id_project_activity', 'title', 'description', 'created_at']);
        $reviewer = $request->user()->role === 'waspang_tif';
        $canAssign = $reviewer && $this->canAssign($preparation, $boqReady);
        $canChangeMitra = $reviewer && $preparation->canChangeMitra();
        $mitraOptions = $canAssign
            ? User::activeMitraOptions()
            : collect();

        $ihldMetadata = app(DatabaseSchemaInspector::class)->hasTable('lop_ihld_metadata')
            ? $preparation->ihldMetadata()->with('location')->first()
            : null;

        $goDeploySla = LopSla::goDeploy($preparation->go_deploy_started_at, $preparation->lop);
        $view = view('admin.preparation.show', compact('preparation', 'boqReady', 'documents', 'categories', 'history',
            'mitraOptions', 'canAssign', 'canChangeMitra', 'ihldMetadata', 'goDeploySla'));

        return $request->boolean('modal') ? $view->fragment('preparation-detail') : $view;
    }

    public function actionForm(Request $request, int $lop, string $action)
    {
        $preparation = $this->find($request, $lop)->load(['lop' => fn ($query) => $query
            ->select(['id_lop', 'lop_name', 'package_id', 'status_progress', 'is_golive'])
            ->selectRaw('CASE WHEN '.Lop::boqPlanReadySql().' THEN 1 ELSE 0 END AS boq_plan_ready')]);
        $boqReady = (bool) $preparation->lop->boq_plan_ready;

        if ($action !== 'review') {
            $isAssign = $action === 'assign';
            abort_unless($isAssign ? $this->canAssign($preparation, $boqReady) : $preparation->canChangeMitra(), 409);
            $currentMitra = $isAssign ? null : $preparation->mitra()->first(['id_user', 'name', 'mitra_name']);
            $assignUrl = route('pt3.preparation.assign', $lop);
            $lopName = $preparation->lop->lop_name;
            $currentMitraId = $isAssign ? null : (int) $preparation->mitra_id;

            return view('admin.preparation.assign-form', compact('assignUrl', 'lopName', 'currentMitra', 'currentMitraId') + [
                'approvesGoDeploy' => $preparation->review_status === 'pending',
                'mitraOptions' => User::activeMitraOptions($currentMitraId),
            ]);
        }

        abort_unless($preparation->review_status === 'pending'
            && in_array($preparation->lop->status_progress, Pt3PreparationWorkflow::WAITING_DELIVERY_STAGES, true), 409);
        $latestDocumentIds = $preparation->documents()->selectRaw('MAX(id)')->groupBy('category');
        $documents = $preparation->documents()->whereIn('id', $latestDocumentIds)
            ->get(['id', 'category', 'original_name'])->keyBy('category');

        $goDeploySla = LopSla::goDeploy($preparation->go_deploy_started_at, $preparation->lop);

        return view('admin.preparation.review-form', compact('preparation', 'boqReady', 'documents', 'goDeploySla'));
    }

    public function timeline(Request $request, int $lop)
    {
        $item = $this->find($request, $lop)->lop()->firstOrFail();

        return app(DashboardController::class)->timelineForLop($item);
    }

    public function boq(Request $request, int $lop)
    {
        $item = $this->find($request, $lop)->lop()->firstOrFail();
        $round = app(DatabaseSchemaInspector::class)->hasTables(['boq_survey_rounds', 'boq_survey_round_items'])
            ? BoqSurveyRound::where('lop_id', $item->getKey())->where('status', 'completed')->latest('round_number')->first()
            : null;
        $items = $round
            ? $round->items()->orderBy('id')->simplePaginate(25, ['designator', 'item_name', 'unit', 'quantity_plan', 'quantity_survey'])
            : $item->boqItems()->where('project_id', $item->project_id)->orderBy('id_boq')
                ->simplePaginate(25, ['designator', 'item_name', 'unit', 'quantity_plan']);

        return view('admin.preparation.boq-detail', ['lop' => $item, 'items' => $items, 'round' => $round]);
    }

    public function upload(Request $request, int $lop)
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Pt3Preparation::DOCUMENTS))],
            'file' => 'required|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:20480',
        ]);
        $this->workflow->upload($this->find($request, $lop), $request->user(), $data['category'], $data['file']);

        return back()->with('success', 'Berkas tersimpan. Periksa status pengajuan di halaman ini.');
    }

    public function submit(Request $request, int $lop)
    {
        $this->workflow->submit($this->find($request, $lop), $request->user());

        return back()->with('success', 'Pengajuan masuk ke Inbox Waspang TIF sesuai district.');
    }

    public function review(Request $request, int $lop)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,return',
            'note' => 'required_if:decision,return|nullable|string|max:3000',
        ]);
        $approved = $data['decision'] === 'approve';
        $this->workflow->review($this->find($request, $lop), $request->user(), $approved, $data['note'] ?? null);

        return back()->with('success', $approved ? 'Go Deploy disetujui.' : 'Pengajuan dikembalikan ke Admin TIF.');
    }

    public function assign(Request $request, int $lop)
    {
        $data = $request->validate(['mitra_id' => 'required|integer|min:1']);
        $this->workflow->assign($this->find($request, $lop), $request->user(), (int) $data['mitra_id']);

        return back()->with('success', 'Mitra sudah ditugaskan ke LOP.');
    }

    public function reassign(Request $request, int $lop)
    {
        $data = $request->validate([
            'current_mitra_id' => 'required|integer|min:1',
            'mitra_id' => 'required|integer|min:1|different:current_mitra_id',
        ]);
        $this->workflow->reassign($this->find($request, $lop), $request->user(), (int) $data['current_mitra_id'], (int) $data['mitra_id']);

        return back()->with('success', 'Penugasan sudah dipindahkan ke Mitra baru.');
    }

    public function resetAssignment(Request $request, int $lop)
    {
        $data = $request->validate(['current_mitra_id' => 'required|integer|min:1']);
        $this->workflow->resetAssignment($this->find($request, $lop), $request->user(), (int) $data['current_mitra_id']);

        return back()->with('success', 'Penugasan dilepas. LOP dapat ditugaskan kembali dari Inbox Waspang TIF.');
    }

    public function download(Request $request, int $lop, int $document)
    {
        $preparation = $this->find($request, $lop);
        $file = $preparation->documents()->findOrFail($document, ['id', 'path', 'original_name']);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    public function template()
    {
        return IhldWorkbook::download('template-id-ihld-pt3.xlsx');
    }

    public function uploadKml(Request $request, int $lop, ProjectController $projects)
    {
        $preparation = $this->find($request, $lop);

        return $projects->uploadKml($request, $preparation->project_id, $preparation->lop_id);
    }

    public function kmlForm(Request $request, int $lop)
    {
        $preparation = $this->find($request, $lop)->load([
            'lop:id_lop,project_id,lop_name',
            'lop.project:id_project,kml_file',
        ]);

        $activeKml = $preparation->lop->project->kml_file;
        $activeKmlName = null;
        if ($activeKml) {
            $lastUpload = ProjectActivityLog::where('project_id', $preparation->project_id)
                ->where('activity_type', 'survey_admin_kml_uploaded')
                ->latest('id_project_activity')->first(['meta']);
            $activeKmlName = ($lastUpload?->meta['kml_path'] ?? null) === $activeKml
                ? ($lastUpload->meta['original_name'] ?? basename($activeKml))
                : basename($activeKml);
        }

        return view('admin.preparation.kml-form', compact('preparation', 'activeKml', 'activeKmlName'));
    }

    public function removeKml(Request $request, int $lop, ProjectKml $kml)
    {
        $preparation = $this->find($request, $lop);
        $data = $request->validate(['kml_version' => 'required|string|size:64']);
        $kml->remove($preparation->project_id, $preparation->lop_id, $data['kml_version']);

        return back()->with('success', 'KML dihapus dari desain aktif. Versi sebelumnya tersimpan di riwayat.');
    }

    public function viewKml(Request $request, int $lop)
    {
        $preparation = $this->find($request, $lop)->load('lop.project:id_project,project_name,kml_file');
        $project = $preparation->lop->project;
        $disk = Storage::disk('public');
        abort_unless($project?->kml_file && $disk->exists($project->kml_file), 404, 'File KML belum tersedia.');

        if ($request->boolean('file')) {
            return $disk->response($project->kml_file, null, [
                'Content-Type' => 'application/vnd.google-earth.kml+xml',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return view('admin.projects.kml-map', [
            'project' => $project,
            'mapTitle' => $preparation->lop->lop_name,
            'kmlUrl' => route('pt3.preparation.view-kml', ['lop' => $lop, 'file' => 1]),
            'backUrl' => route('pt3.preparation.index'),
        ]);
    }

    private function find(Request $request, int $lop): Pt3Preparation
    {
        return Pt3Preparation::where('lop_id', $lop)
            ->when(in_array($request->user()->role, ['admin_tif', 'superadmin'], true), fn ($query) => $query->whereHas('lop',
                fn ($item) => app(AdminTifAreaScope::class)->apply($item, $request->user())))
            ->when($request->user()->role === 'waspang_tif', fn ($query) => $query->forDistrict($request->user())
                ->whereIn('review_status', ['pending', 'returned', 'verified', 'assigned']))
            ->firstOrFail();
    }

    private function canAssign(Pt3Preparation $preparation, bool $boqReady): bool
    {
        return $preparation->canAssignMitra()
            && ($boqReady || ! in_array($preparation->lop->status_progress, Pt3PreparationWorkflow::WAITING_DELIVERY_STAGES, true));
    }
}
