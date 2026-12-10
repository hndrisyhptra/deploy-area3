<?php

namespace App\Http\Middleware;

use App\Models\Pt2Evidence;
use App\Models\Pt2Lop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPt2FieldAssignment
{
    public function handle(Request $request, Closure $next): Response
    {
        $lopId = $request->route('lop_id');
        if ($request->routeIs('teknisi.pt2.deleteEvidence', 'teknisi.pt2.replaceEvidence')) {
            $lopId = Pt2Evidence::whereKey($request->route('id'))->value('pt2_lop_id');
            abort_if($lopId === null, 404);
        }

        if ($lopId !== null) {
            $lop = Pt2Lop::whereHas('assignment', fn ($assignment) => $assignment->where('teknisi_id', $request->user()->getKey()))
                ->find($lopId, ['id_pt2_lop', 'is_golive', 'status_progress']);
            abort_unless($lop, 403);
            abort_if(! $request->isMethodSafe() && ($lop->is_golive || $lop->status_progress === 'golive'), 403);
        }

        return $next($request);
    }
}
