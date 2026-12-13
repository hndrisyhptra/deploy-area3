<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $entered = DB::table('lop_stage_histories')->selectRaw('lop_id, MIN(entered_at) as started_at')
            ->where('stage_code', 'go_deploy')->whereNotNull('entered_at')->groupBy('lop_id');
        DB::table('pt3_preparations as prep')->joinSub($entered, 'first_go_deploy', 'first_go_deploy.lop_id', '=', 'prep.lop_id')
            ->where(fn (Builder $query) => $query->whereNull('prep.go_deploy_started_at')
                ->orWhereColumn('prep.go_deploy_started_at', '!=', 'first_go_deploy.started_at'))
            ->select(['prep.id', 'first_go_deploy.started_at'])
            ->chunkById(200, function ($rows): void {
                DB::transaction(function () use ($rows): void {
                    foreach ($rows as $row) {
                        DB::table('pt3_preparations')->where('id', $row->id)
                            ->update(['go_deploy_started_at' => $row->started_at]);
                    }
                });
            }, 'prep.id', 'id');
    }

    public function down(): void
    {
        // Retain the verified timestamps when rolling back application code.
    }
};
