<?php

namespace App\Http\Controllers;

use App\Models\BautGeneratePt2;
use App\Models\LactGeneratePt2;
use App\Models\Pt2Lop;
use App\Models\Pt3ClosingDocument;
use App\Models\Scopes\OperationalLocationScope;
use App\Models\User;
use App\Services\AdminTifAreaScope;
use App\Services\LopClosingWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ResultFileController extends Controller
{
    public const CATEGORIES = [
        'pt3' => 'PT 3',
        'pt2' => 'PT 2',
        'pt2_untsel' => 'PT 2 UNTSEL',
    ];

    public function __construct(
        private readonly LopClosingWorkflow $closingWorkflow,
        private readonly AdminTifAreaScope $areaScope,
    ) {}

    public function index(Request $request, string $kind)
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(self::CATEGORIES))],
            'search' => 'nullable|string|max:100',
        ]);
        $category = $filters['category'] ?? 'pt3';
        $search = trim($filters['search'] ?? '');
        $query = $this->documents($request->user(), $kind, $category, $search);
        $key = $query->getModel()->getKeyName();
        $records = $query->select([$key, $category === 'pt3' ? 'lop_id' : 'pt2_lop_id', 'generated_at'])
            ->orderByDesc('generated_at')->orderByDesc($key)->simplePaginate(15)->withQueryString();
        $locationLabel = $this->areaScope->label($request->user());

        return view('closing.result-files', compact('records', 'kind', 'category', 'search', 'locationLabel'));
    }

    public function show(Request $request, string $kind, string $category, int $document)
    {
        $record = $this->findDocument($request->user(), $kind, $category, $document);

        return view('closing.result-file-preview', compact('record', 'kind', 'category'));
    }

    public function file(Request $request, string $kind, string $category, int $document)
    {
        $record = $this->findDocument($request->user(), $kind, $category, $document);
        $disk = Storage::disk($category === 'pt3' ? 'local' : 'public');
        $path = $category === 'pt3' ? $record->generated_path : $record->generated_file_path;
        abort_unless($disk->exists($path), 404, 'Berkas Word tidak ditemukan.');
        $lopName = Str::limit(Str::slug($record->lop->id_ihld ?: (string) $record->lop->lop_name), 100, '')
            ?: $record->lop->getKey();

        return $disk->response($path, strtoupper($kind).'-'.$lopName.'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'private, no-store',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    private function findDocument(User $user, string $kind, string $category, int $document): Model
    {
        return $this->documents($user, $kind, $category)->findOrFail($document);
    }

    private function documents(User $user, string $kind, string $category, string $search = ''): Builder
    {
        $pt3 = $category === 'pt3';
        if ($pt3) {
            $documents = Pt3ClosingDocument::where('kind', $kind)->whereNotNull('generated_path');
            $lops = $this->closingWorkflow->eligibleLops($user, 'pt3')
                ->whereHas('closing', fn (Builder $closing) => $closing->whereNotNull('ut_at'));
        } else {
            $documents = ($kind === 'baut' ? BautGeneratePt2::query() : LactGeneratePt2::query())
                ->where('status', 'final')->whereNotNull('generated_file_path');
            $lops = Pt2Lop::withoutGlobalScope(OperationalLocationScope::class)
                ->whereHas('project', fn (Builder $project) => $project->forUntsel($category === 'pt2_untsel'));
            $this->areaScope->apply($lops, $user, 'pt2_lops', pt2: true, includeWaspang: true);
        }

        if ($search !== '') {
            $lops->where(fn (Builder $lop) => $lop->where('lop_name', 'like', '%'.$search.'%')
                ->orWhere('id_ihld', 'like', $search.'%'));
        }

        return $documents->whereIn($pt3 ? 'lop_id' : 'pt2_lop_id', $lops->select($pt3 ? 'id_lop' : 'id_pt2_lop'))
            ->with($pt3
                ? 'lop:id_lop,lop_name,id_ihld,branch'
                : ['lop:id_pt2_lop,pt2_project_id,lop_name,id_ihld,branch', 'lop.project:id_pt2_project,branch']);
    }
}
