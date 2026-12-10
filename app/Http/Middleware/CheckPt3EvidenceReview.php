<?php

namespace App\Http\Middleware;

use App\Models\Evidence;
use App\Models\Pt3Preparation;
use App\Services\DatabaseSchemaInspector;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPt3EvidenceReview
{
    public function __construct(private DatabaseSchemaInspector $schema) {}

    public function handle(Request $request, Closure $next): Response
    {
        $reviewer = $request->user()->role === 'waspang_tif';
        if ($request->routeIs('admin.evidences.approval')) {
            return $next($request);
        }

        if (! $reviewer && ! $this->schema->hasTable('pt3_preparations')) {
            return $next($request);
        }

        $projectId = $request->route('project');
        if ($request->routeIs('admin.evidences.bulkReview')) {
            $projectId = $request->validate(['project_id' => 'required|integer|min:1'])['project_id'];
        }

        $ids = null;
        if ($request->routeIs('admin.evidences.bulk-approve')) {
            $ids = $request->validate([
                'evidence_ids' => 'required|array|max:500',
                'evidence_ids.*' => 'integer|min:1|distinct',
            ])['evidence_ids'];
        } elseif ($request->route('id') !== null) {
            $ids = [(int) $request->route('id')];
        }

        $preparations = Pt3Preparation::query();
        if ($ids !== null) {
            $projects = Evidence::whereKey($ids)->select('project_id');
            if ($reviewer) {
                $allowed = (clone $preparations)->forDistrict($request->user())->where('review_status', 'assigned')->select('project_id');
                abort_unless((clone $projects)->whereIn('project_id', $allowed)->count() === count($ids), 403);

                return $next($request);
            }
            $preparations->whereIn('project_id', $projects);
        } elseif (is_scalar($projectId)) {
            $preparations->where('project_id', $projectId);
        } else {
            abort_if($reviewer, 403);

            return $next($request);
        }

        if ($reviewer) {
            abort_unless($preparations->forDistrict($request->user())->where('review_status', 'assigned')->exists(), 403);
        } else {
            abort_if($preparations->exists(), 403, 'Approval LOP ini dilakukan oleh Waspang TIF di district penugasan.');
        }

        return $next($request);
    }
}
