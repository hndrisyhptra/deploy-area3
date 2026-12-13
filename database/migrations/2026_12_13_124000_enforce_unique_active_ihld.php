<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ARCHIVE = 'archived_duplicate_ihld_lops';

    private const CHILDREN = ['lop_ihld_metadata', 'lop_stage_histories'];

    public function up(): void
    {
        $discard = $this->pt3OrphanDuplicates();
        $this->assertOtherDuplicatesAreAbsent();
        $this->assertNoOperationalReferences($discard);

        if (! Schema::hasTable(self::ARCHIVE)) {
            Schema::create(self::ARCHIVE, function (Blueprint $table): void {
                $table->unsignedBigInteger('lop_id')->primary();
                $table->unsignedBigInteger('active_lop_id');
                $table->json('payload');
                $table->timestamp('archived_at');
            });
        }

        DB::transaction(function () use ($discard): void {
            foreach (array_chunk($discard, 100, true) as $batch) {
                $rows = DB::table('lops')->whereIn('id_lop', array_keys($batch))->lockForUpdate()->get();
                $children = collect(self::CHILDREN)->mapWithKeys(fn ($table) => [
                    $table => DB::table($table)->whereIn('lop_id', array_keys($batch))->lockForUpdate()->get()->groupBy('lop_id'),
                ]);
                $now = now();
                DB::table(self::ARCHIVE)->insert($rows->map(fn ($row) => [
                    'lop_id' => $row->id_lop,
                    'active_lop_id' => $batch[$row->id_lop],
                    'payload' => json_encode([
                        'lop' => $row,
                        'children' => $children->map(fn ($grouped) => $grouped->get($row->id_lop, [])),
                    ], JSON_THROW_ON_ERROR),
                    'archived_at' => $now,
                ])->all());
                foreach (self::CHILDREN as $table) {
                    DB::table($table)->whereIn('lop_id', array_keys($batch))->delete();
                }
                DB::table('lops')->whereIn('id_lop', array_keys($batch))->delete();
            }
        });

        foreach (['lops', 'pt2_lops'] as $table) {
            if (! Schema::hasColumn($table, 'normalized_ihld')) {
                Schema::table($table, fn (Blueprint $columns) => $columns->string('normalized_ihld')
                    ->virtualAs("NULLIF(UPPER(TRIM(id_ihld)), '')"));
            }
            if (! Schema::hasIndex($table, $table.'_normalized_ihld_unique')) {
                Schema::table($table, fn (Blueprint $columns) => $columns
                    ->unique('normalized_ihld', $table.'_normalized_ihld_unique'));
            }
        }
    }

    private function pt3OrphanDuplicates(): array
    {
        $duplicates = DB::table('lops')->selectRaw("UPPER(TRIM(id_ihld)) as ihld")
            ->whereRaw("NULLIF(TRIM(id_ihld), '') IS NOT NULL")
            ->groupByRaw('UPPER(TRIM(id_ihld))')->havingRaw('COUNT(*) > 1');
        $groups = DB::table('lops as l')->joinSub($duplicates, 'duplicates', function ($join): void {
            $join->on('duplicates.ihld', '=', DB::raw('UPPER(TRIM(l.id_ihld))'));
        })->leftJoin('projects as p', 'p.id_project', '=', 'l.project_id')
            ->leftJoin('pt3_preparations as prep', 'prep.lop_id', '=', 'l.id_lop')
            ->get(['l.id_lop', 'l.branch', 'l.lop_name', 'l.status_progress', 'l.is_golive', 'l.sdi_approval_status',
                'p.id_project as active_project', 'prep.id as preparation', 'duplicates.ihld'])
            ->groupBy('ihld');

        $archive = [];
        foreach ($groups as $rows) {
            $linked = $rows->whereNotNull('active_project');
            $active = $linked->first();
            if ($linked->count() !== 1 || ! $active->preparation) {
                throw new RuntimeException('Terdapat ID IHLD PT3 ganda tanpa satu LOP aktif yang jelas. Rekonsiliasi dihentikan.');
            }
            foreach ($rows->whereNull('active_project') as $orphan) {
                if ($orphan->preparation || $orphan->is_golive || ! in_array($orphan->sdi_approval_status, [null, '', 'pending'], true)
                    || $orphan->status_progress !== 'inisiasi'
                    || mb_strtoupper(trim($orphan->lop_name)) !== mb_strtoupper(trim($active->lop_name))
                    || mb_strtoupper(trim((string) $orphan->branch)) !== mb_strtoupper(trim((string) $active->branch))) {
                    throw new RuntimeException('Ada duplikat PT3 dengan identitas berbeda atau riwayat operasional. Rekonsiliasi dihentikan.');
                }
                $archive[$orphan->id_lop] = $active->id_lop;
            }
        }

        return $archive;
    }

    private function assertOtherDuplicatesAreAbsent(): void
    {
        $normalized = DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb'
            ? 'UPPER(TRIM(id_ihld)) COLLATE utf8mb4_unicode_ci' : 'UPPER(TRIM(id_ihld))';
        $both = DB::table('lops')->selectRaw($normalized.' as ihld')
            ->whereRaw("NULLIF(TRIM(id_ihld), '') IS NOT NULL")->distinct();
        $pt2 = DB::table('pt2_lops')->whereRaw("NULLIF(TRIM(id_ihld), '') IS NOT NULL");
        if ((clone $pt2)->groupByRaw('UPPER(TRIM(id_ihld))')->havingRaw('COUNT(*) > 1')->exists()
            || $pt2->whereIn(DB::raw($normalized), $both)->exists()) {
            throw new RuntimeException('Ada ID IHLD ganda di PT2 atau antar kategori. Tinjau LOP terkait sebelum menambah batas unik.');
        }
    }

    private function assertNoOperationalReferences(array $discard): void
    {
        if ($discard === []) {
            return;
        }
        $orphans = DB::table('lops')->whereIntegerInRaw('id_lop', array_keys($discard));
        if (DB::table('lop_stage_histories')->whereIn('lop_id', (clone $orphans)->select('id_lop'))
            ->where('stage_code', '!=', 'inisiasi')->exists()) {
            throw new RuntimeException('Duplikat memiliki riwayat tahap operasional.');
        }
        foreach (Schema::getTableListing() as $qualifiedTable) {
            $table = \Illuminate\Support\Str::afterLast($qualifiedTable, '.');
            if (in_array($table, ['lops', self::ARCHIVE, ...self::CHILDREN], true)) {
                continue;
            }
            $columns = Schema::getColumnListing($table);
            foreach (['lop_id' => 'id_lop', 'project_id' => 'project_id'] as $column => $source) {
                if (in_array($column, $columns, true)
                    && DB::table($table)->whereIn($column, (clone $orphans)->select($source))->exists()) {
                    throw new RuntimeException("Duplikat IHLD masih dirujuk oleh {$table}.{$column}. Rekonsiliasi dihentikan.");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['lops', 'pt2_lops'] as $table) {
            Schema::table($table, fn (Blueprint $columns) => $columns->dropUnique($table.'_normalized_ihld_unique'));
            Schema::table($table, fn (Blueprint $columns) => $columns->dropColumn('normalized_ihld'));
        }

        DB::transaction(function (): void {
            DB::table(self::ARCHIVE)->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $payload = json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR);
                    DB::table('lops')->insert($payload['lop']);
                    foreach ($payload['children'] as $table => $children) {
                        if ($children !== []) {
                            DB::table($table)->insert($children);
                        }
                    }
                }
            }, 'lop_id');
        });
        Schema::drop(self::ARCHIVE);
    }
};
