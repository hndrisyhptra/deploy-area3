<?php

namespace App\Models\Scopes;

use App\Models\Evidence;
use App\Models\BoqItem;
use App\Models\Pt2BoqItem;
use App\Models\Pt2Evidence;
use App\Models\Pt2Lop;
use App\Models\Pt2Project;
use App\Models\Project;
use App\Services\AdminTifAreaScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class OperationalLocationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! app()->bound('request') || ! request()->hasSession()) {
            return;
        }

        $user = request()->user();
        if ($user?->location_scope === null) {
            return;
        }

        if ($model instanceof Project || $model instanceof Pt2Project) {
            $builder->whereHas('lops');

            return;
        }

        if ($model instanceof Pt2BoqItem) {
            $builder->whereHas('lop');

            return;
        }

        if ($model instanceof Evidence || $model instanceof Pt2Evidence || $model instanceof BoqItem) {
            $lopColumn = $model instanceof Pt2Evidence ? 'pt2_lop_id' : 'lop_id';
            $builder->where(function (Builder $rows) use ($lopColumn, $model): void {
                $rows->whereHas('lop')
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull($model->qualifyColumn($lopColumn))
                        ->whereHas('project', fn (Builder $project) => $project
                            ->has('lops', '=', 1)
                            ->has('lops', '=', 1, 'and', fn (Builder $lops) => $lops->withoutGlobalScope(self::class))));
            });

            return;
        }

        app(AdminTifAreaScope::class)->apply($builder, $user, $model->getTable(), $model instanceof Pt2Lop);
    }
}
