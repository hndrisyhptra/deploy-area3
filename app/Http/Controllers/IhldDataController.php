<?php

namespace App\Http\Controllers;

use App\Models\IhldLocation;
use App\Models\Project;
use App\Models\Pt3Preparation;
use App\Services\BoqWorkbookExport;
use App\Services\IhldData;
use App\Services\ProjectDashboard;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class IhldDataController extends Controller
{
    public function __construct(private IhldData $data) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $category = $filters['category'] ?? 'pt3';
        $base = $this->data->query($category, $filters, $request->user());
        $stats = $this->data->summary($base, $category);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = (int) ($filters['per_page'] ?? 10);
        $items = $this->data->selectRows($base, $category)
            ->orderByDesc($this->data->idColumn($category))->forPage($page, $perPage)->get();
        $lops = new LengthAwarePaginator($items, $stats['total'], $perPage, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);
        $role = $request->user()->role;
        $canImport = match ($role) {
            'superadmin' => true,
            'admin_tif' => $category === 'pt3',
            'admin', 'super_tif' => $category !== 'pt3',
            default => false,
        };

        return view('admin.import.data-ihld', [
            'categories' => IhldData::CATEGORIES,
            'category' => $category,
            'regions' => ProjectDashboard::REGIONS,
            'statusOptions' => $this->data->statusOptions($category),
            'programs' => $category === 'pt3' ? Project::PT3_INTERNAL_PROGRAMS : [],
            'reviewStatuses' => Pt3Preparation::STATUSES,
            'filters' => $filters,
            'stats' => $stats,
            'lops' => $lops,
            'canImport' => $canImport,
            'canExport' => $role !== 'admin_tif',
        ]);
    }

    public function show(Request $request, string $category, int $lop)
    {
        $detail = $this->data->detail($category, $lop, $request->user());
        $item = $detail['item'];
        $role = $request->user()->role;
        $projectRoutes = ['pt3' => 'program.pt3', 'pt2' => 'program.pt2', 'pt2_untsel' => 'program.pt2-untsel'];
        $projectFilter = $category === 'pt3' || $role === 'admin_tif'
            ? ['lop_id' => $lop]
            : ['project_id' => $item->project_id, 'show_all_lops' => 1];

        return view('admin.import.ihld-detail', $detail + [
            'category' => $category,
            'categoryLabel' => IhldData::CATEGORIES[$category],
            'statusOptions' => $this->data->statusOptions($category),
            'projectUrl' => route($projectRoutes[$category], $projectFilter),
            'backUrl' => route('admin.data-ihld', ['category' => $category] + $this->filters($request)),
            'canOpenPreparation' => $detail['hasPreparation'] && in_array($role, ['admin_tif', 'superadmin'], true),
        ]);
    }

    public function export(Request $request, BoqWorkbookExport $writer)
    {
        $filters = $this->filters($request);
        $category = $filters['category'] ?? 'pt3';
        $headers = ['ID IHLD', 'Nama Proyek', 'Nama LOP', 'Kategori', 'Branch', 'STO', 'Batch Program', 'Status Order', 'Status Progress', 'BOQ Plan'];
        $statusOptions = $this->data->statusOptions($category);
        $base = $this->data->query($category, $filters);
        $rows = $this->data->selectRows($base, $category)->lazyById(500, $this->data->idColumn($category), 'lop_id')
            ->map(fn (object $lop) => [
                $lop->id_ihld, $lop->project_name, $lop->lop_name, IhldData::CATEGORIES[$category], $lop->branch,
                $lop->sto, $lop->batch, $lop->status_order, IhldData::statusLabel($lop->status_progress, $statusOptions),
                $lop->has_boq ? 'Siap' : 'Belum siap',
            ]);
        $path = $writer->write($headers, $rows, 'Data ID IHLD');

        return response()->download($path, "data-id-ihld-{$category}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function legacy(Request $request)
    {
        return redirect()->route('admin.data-ihld', [
            'category' => $request->query('type') === 'pt2' ? 'pt2' : 'pt3',
        ]);
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(IhldData::CATEGORIES))],
            'search' => 'nullable|string|max:150',
            'region' => ['nullable', Rule::in(array_keys(ProjectDashboard::REGIONS))],
            'branch' => 'nullable|string|max:100',
            'program' => ['nullable', Rule::in(Project::PT3_INTERNAL_PROGRAMS)],
            'status_progress' => 'nullable|string|max:50',
            'review_status' => ['nullable', Rule::in(array_keys(Pt3Preparation::STATUSES))],
            'per_page' => ['nullable', Rule::in([10, 20, 50])],
        ]);

        if (isset($filters['branch'])) {
            $filters['branch'] = IhldLocation::branchKey($filters['branch']);
        }

        return $filters;
    }
}
