<?php

namespace App\Http\Controllers;

use App\Services\AssignmentMonitoring;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonitoringAssignController extends Controller
{
    public function index(Request $request, AssignmentMonitoring $monitoring)
    {
        $filters = $request->validate([
            'category' => ['nullable', Rule::in(AssignmentMonitoring::CATEGORIES)],
            'branch' => 'nullable|string|max:100',
            'search' => 'nullable|string|max:100',
        ]);
        $search = trim($filters['search'] ?? '');
        $query = $monitoring->query($request->user());
        $items = (clone $query)
            ->when($filters['category'] ?? null, fn ($rows, $category) => $rows->where('category', $category))
            ->when($filters['branch'] ?? null, fn ($rows, $branch) => $rows->where('branch', $branch))
            ->when($search !== '', function ($rows) use ($search): void {
                $keyword = '%'.$search.'%';
                $rows->where(fn ($matches) => $matches
                    ->where('lop_name', 'like', $keyword)->orWhere('id_ihld', 'like', $keyword)
                    ->orWhere('project_name', 'like', $keyword)->orWhere('mitra_name', 'like', $keyword)
                    ->orWhere('mitra_company', 'like', $keyword));
            })
            ->orderByDesc('assigned_at')->orderBy('category')->orderByDesc('lop_id')->paginate(15)->withQueryString();
        $branches = $query->select('branch')->whereNotNull('branch')->distinct()->orderBy('branch')->pluck('branch');

        return view('admin.assign-waspang.monitoring', [
            'items' => $items,
            'branches' => $branches,
            'categories' => AssignmentMonitoring::CATEGORIES,
            'filters' => $filters,
        ]);
    }
}
