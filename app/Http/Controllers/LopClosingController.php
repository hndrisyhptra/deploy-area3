<?php

namespace App\Http\Controllers;

use App\Models\LopClosing;
use App\Models\Pt2Project;
use App\Services\EvidenceUploadLimits;
use App\Services\LopClosingWorkflow;
use App\Services\LopSla;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LopClosingController extends Controller
{
    public function __construct(private readonly LopClosingWorkflow $workflow) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(['pt3', 'pt2', 'pt2_untsel'])],
            'tab' => ['nullable', Rule::in(['active', 'history'])],
            'search' => 'nullable|string|max:100',
        ]);
        $category = $filters['category'] ?? null;
        $search = trim($filters['search'] ?? '');
        $tab = $filters['tab'] ?? 'active';
        $admin = $request->user()->role === 'admin_tif';
        $pt3 = $this->workflow->eligibleLops($request->user(), 'pt3')->select('id_lop');
        $pt2 = $this->workflow->eligibleLops($request->user(), 'pt2')->select('id_pt2_lop');
        foreach ([$pt3, $pt2] as $lops) {
            $lops->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $filter) => $filter
                ->where('lop_name', 'like', '%'.$search.'%')->orWhere('id_ihld', 'like', $search.'%')));
        }
        if (in_array($category, ['pt2', 'pt2_untsel'], true)) {
            $pt2->whereHas('project', fn (Builder $query) => $query->forUntsel($category === 'pt2_untsel'));
        }

        $cases = LopClosing::with(['lop.pt3ClosingDocuments:lop_id,kind,generated_at,generated_path,baut_source_path',
            'pt2Lop.project:id_pt2_project,program', 'requester:id_user,name', 'approver:id_user,name'])
            ->whereNotNull('request_at')
            ->when(! $admin, fn (Builder $query) => $query->whereNotNull('appointment_at'))
            ->when($tab === 'active',
                fn (Builder $query) => $query->whereNull($admin ? 'appointment_at' : 'rekon_at'),
                fn (Builder $query) => $query->whereNotNull($admin ? 'appointment_at' : 'rekon_at'))
            ->where(function (Builder $query) use ($category, $pt3, $pt2): void {
                if ($category === null || $category === 'pt3') {
                    $query->whereIn('lop_id', $pt3);
                }
                if ($category !== 'pt3') {
                    $query->orWhereIn('pt2_lop_id', $pt2);
                }
            })->latest('updated_at')->orderByDesc('id')->simplePaginate(20)->withQueryString();

        $readyPt2 = $cases->getCollection()->filter(fn (LopClosing $closing) => $closing->ut_at)
            ->pluck('pt2Lop')->filter();
        (new Collection($readyPt2->values()->all()))->load([
            'finalBautDocument:id_baut_generate,baut_generates.pt2_lop_id,generated_at,generated_file_path',
            'finalLactDocument:id_lact_generate,lact_generates.pt2_lop_id,generated_at,generated_file_path,baut_source_id',
        ]);
        $closingSlas = $cases->getCollection()->mapWithKeys(function (LopClosing $closing): array {
            $lop = $closing->lop ?? $closing->pt2Lop;

            return $lop ? [$closing->getKey() => LopSla::closing($lop, $closing)] : [];
        });
        $wordActions = $cases->getCollection()->mapWithKeys(function (LopClosing $closing) use ($admin): array {
            $lop = $closing->lop ?? $closing->pt2Lop;

            return $lop ? [$closing->getKey() => $this->workflow->wordActions($lop, $closing, ! $admin)] : [];
        });
        $reconciliationIssues = $cases->getCollection()->filter(fn (LopClosing $closing) =>
            $closing->nextStep() === 'rekon' && ($closing->lop || $closing->pt2Lop))
            ->mapWithKeys(fn (LopClosing $closing) => [
                $closing->getKey() => $this->workflow->reconciliationIssue($closing->lop ?? $closing->pt2Lop),
            ]);

        return view('closing.index', compact('cases', 'admin', 'category', 'tab', 'search', 'closingSlas', 'wordActions', 'reconciliationIssues'));
    }

    public function show(Request $request, string $type, int $lop)
    {
        [$item, $closing] = $this->visibleCase($request, $type, $lop);
        $role = $request->user()->role;
        $field = in_array($role, ['waspang', 'teknisi'], true);
        $next = $closing->nextStep();
        $canAdvance = match ($role) {
            'admin_tif' => $next === 'appointment',
            'waspang_tif' => isset(LopClosing::VERIFICATIONS[$next]),
            default => $next === 'request',
        };
        $program = $type === 'pt3' ? 'PT 3' : ($item->project?->program === Pt2Project::PROGRAM_UNTSEL ? 'PT 2 UNTSEL' : 'PT 2');

        $closingSla = LopSla::closing($item, $closing);
        $wordActions = $field ? [] : $this->workflow->wordActions($item, $closing, $role === 'waspang_tif');
        $reconciliationIssue = $canAdvance && $next === 'rekon' ? $this->workflow->reconciliationIssue($item) : null;

        return view('closing.show', compact('item', 'closing', 'role', 'field', 'next', 'canAdvance', 'program', 'type',
            'closingSla', 'wordActions', 'reconciliationIssue'));
    }

    public function submit(Request $request, string $type, int $lop)
    {
        return $this->advance($request, $type, $lop, 'request');
    }

    public function approve(Request $request, string $type, int $lop)
    {
        return $this->advance($request, $type, $lop, 'appointment');
    }

    public function verify(Request $request, string $type, int $lop, string $step)
    {
        return $this->advance($request, $type, $lop, $step);
    }

    public function download(Request $request, string $type, int $lop, string $step)
    {
        [, $closing] = $this->visibleCase($request, $type, $lop);
        abort_if(in_array($request->user()->role, ['waspang', 'teknisi'], true) && $step !== 'request', 403);
        $path = $closing->{$step.'_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, LopClosing::STEPS[$step][1].'.'.pathinfo($path, PATHINFO_EXTENSION));
    }

    private function advance(Request $request, string $type, int $lop, string $step)
    {
        $data = $request->validate([
            'document' => [
                $step === 'appointment' ? 'required' : 'nullable', 'file',
                'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,webp', 'max:'.EvidenceUploadLimits::FILE_KIB,
            ],
            'confirmed' => isset(LopClosing::VERIFICATIONS[$step]) ? 'accepted' : 'nullable',
        ], ['confirmed.accepted' => 'Centang konfirmasi tahap sebelum melanjutkan.'],
            ['document' => LopClosing::STEPS[$step][1]]);

        $this->workflow->advance($request->user(), $type, $lop, $step, $data['document'] ?? null);

        $message = $step === 'appointment'
            ? 'Permintaan disetujui dan diteruskan ke Waspang TIF.'
            : LopClosing::STEPS[$step][0].' berhasil disimpan.';

        if ($step !== 'request' && $request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return back()->with('success', $message);
    }

    private function visibleCase(Request $request, string $type, int $lop): array
    {
        $item = $this->workflow->eligibleLops($request->user(), $type)->findOrFail($lop);
        $query = LopClosing::where(LopClosingWorkflow::lopColumn($type), $lop);
        $closing = match ($request->user()->role) {
            'admin_tif' => $query->whereNotNull('request_at')->firstOrFail(),
            'waspang_tif' => $query->whereNotNull('appointment_at')->firstOrFail(),
            default => $query->first() ?? new LopClosing,
        };

        return [$item, $closing];
    }
}
