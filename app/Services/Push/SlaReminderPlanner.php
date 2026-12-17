<?php

namespace App\Services\Push;

use App\Models\Notification;
use App\Models\PushMessage;
use App\Models\User;
use App\Services\AdminTifAreaScope;
use App\Services\OperationalMonitoringService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reminder SLA Time to Deploy dan eskalasi L1–L4 sesuai bispro
 * (docs/mobile/Bispro Konstruksi Deployment FBB.pptx, slide 4/7/11/25/27).
 *
 * - Alert tahap (L1): H-3, H-1, H, dan >H terhadap batas durasi tahap
 *   (Inisiasi, MoS, Instalasi, Finish Install, GoLive). Timer tiap tahap
 *   berjalan sejak LOP masuk tahap itu (PT3: lop_stage_histories; PT2:
 *   eviden/assignment pertama tahap), jadi tahap yang selesai cepat langsung
 *   memulai timer tahap berikutnya. >H diulang setiap hari sampai selesai.
 *   Penerima: Mitra/Teknisi yang di-assign + Admin yang meng-assign.
 * - L2 TIF District: LOP tidak bergerak >= 3 hari, atau tahap lewat >= 3 hari.
 * - L3 TIF Region: umur >= 60% batas Stage 1 dan belum Finishing.
 * - L4 TIF Area: umur >= 80% batas Stage 1, lewat Stage 1, lewat Stage 2.
 *   (L3/L4 memakai umur total sejak Go Deploy: 35/45 hari PT3, 6 hari PT2.)
 *
 * Semua pesan memakai dedupe key sehingga command aman dijalankan ulang.
 */
class SlaReminderPlanner
{
    public const STAGE_LABELS = [
        'inisiasi' => 'Inisiasi',
        'mos' => 'MoS',
        'instalasi' => 'Instalasi',
        'finish_install' => 'Finish Install',
        'golive' => 'GoLive',
    ];

    private const STAGE_ACTIONS = [
        'inisiasi' => 'Lengkapi PID, BOQ, KML, dan assignment.',
        'mos' => 'Selesaikan Material Delivery dan Persiapan Instalasi.',
        'instalasi' => 'Selesaikan pemasangan dan pengukuran.',
        'finish_install' => 'Selesaikan Finishing dan submit FI-OGP.',
        'golive' => 'Selesaikan verifikasi SDI dan Go Live IHLD.',
    ];

    private const PT3_STAGE_MAP = [
        'go_deploy' => 'inisiasi', 'inisiasi' => 'inisiasi', 'survey' => 'inisiasi', 'drm' => 'inisiasi', 'perizinan' => 'inisiasi',
        'material_delivery' => 'mos', 'persiapan_instalasi' => 'mos',
        'instalasi' => 'instalasi', 'pengukuran' => 'instalasi',
        'finishing' => 'finish_install',
        'fi_ogp_golive' => 'golive',
    ];

    private const PT2_STAGE_MAP = [
        'inisiasi' => 'inisiasi', 'preparation' => 'inisiasi', 'persiapan' => 'inisiasi',
        'survey' => 'mos',
        'instalasi' => 'instalasi', 'progress' => 'instalasi',
        'finishing' => 'finish_install', 'redaman' => 'finish_install', 'dismantle' => 'finish_install', 'mancore' => 'finish_install',
        'fi_ogp_golive' => 'golive',
    ];

    /** @var array<string, Collection<int, User>> */
    private array $roleUsers = [];

    /** @var array<string, array<int, bool>> visibilitas LOP per user */
    private array $visible = [];

    public function __construct(
        private readonly PushNotifier $notifier,
        private readonly AdminTifAreaScope $areaScope,
    ) {}

    /**
     * Hitung (dan bila $dryRun=false, kirim) reminder untuk hari $today.
     *
     * @return array{lops: int, planned: list<array<string, mixed>>, created: int, skipped: list<string>}
     */
    public function run(CarbonImmutable $today, bool $dryRun = false, ?string $onlyLop = null): array
    {
        $today = $today->startOfDay();
        $lops = $this->pt3Lops()->concat($this->pt2Lops())
            ->when($onlyLop, fn (Collection $rows) => $rows->filter(fn (array $lop) => $lop['key'] === $onlyLop))
            ->values();

        $monitoring = $this->monitoringRows();
        $entries = $this->pt3StageEntries($lops->where('type', 'pt3')->pluck('id')->all());
        $planned = [];
        $skipped = [];
        $created = 0;

        foreach ($lops as $lop) {
            $start = $lop['start'];
            if ($start === null) {
                $skipped[] = $lop['key'].': tanpa tanggal Go Deploy';

                continue;
            }
            if ($start->lt(CarbonImmutable::parse(config('push.sla.counted_from', '2026-12-01')))) {
                $skipped[] = $lop['key'].': carry over (Go Deploy sebelum '.config('push.sla.counted_from', '2026-12-01').')';

                continue;
            }
            if ($lop['stage'] === null) {
                $skipped[] = $lop['key'].': status '.$lop['status'].' di luar tahap SLA';

                continue;
            }

            $lop['age'] = (int) $start->diffInDays($today);
            $lop['idle'] = $monitoring[$lop['key']]['idle'] ?? null;
            $lop['stage_entered'] = $lop['type'] === 'pt3'
                ? ($entries[$lop['id']] ?? null)
                : ((self::PT2_STAGE_MAP[$monitoring[$lop['key']]['stage'] ?? ''] ?? null) === $lop['stage'] ? ($monitoring[$lop['key']]['entered'] ?? null) : null);

            foreach ($this->plan($lop, $today) as $item) {
                $planned[] = $item + ['lop' => $lop['key'], 'lop_name' => $lop['name']];
                if (! $dryRun) {
                    $created += $this->deliver($lop, $item);
                }
            }
        }

        return ['lops' => $lops->count(), 'planned' => $planned, 'created' => $created, 'skipped' => $skipped];
    }

    /** @return list<array<string, mixed>> */
    public function plan(array $lop, CarbonImmutable $today): array
    {
        $class = $lop['class'];
        $durations = (array) config("push.sla.stage_durations.{$class}", []);
        [$stage1, $stage2] = config("push.sla.stage_limits.{$class}", [35, 55]);
        $stage = $lop['stage'];
        $items = [];
        $label = self::STAGE_LABELS[$stage];
        $ident = trim($lop['name'].($lop['ihld'] ? ' ('.$lop['ihld'].')' : ''));
        [$entered, $due] = $this->stageWindow($lop, $durations);
        $marker = null;

        if ($due !== null) {
            $duration = (int) $durations[$stage];
            $daysLeft = (int) round($today->diffInDays($due, false));
            $dueDate = $due->translatedFormat('d M Y');
            $window = "{$duration} hari sejak masuk ".$entered->translatedFormat('d M');
            $stageKey = "{$lop['key']}:{$stage}:".$entered->toDateString();

            if (in_array($daysLeft, (array) config('push.sla.alert_days_before', [3, 1, 0]), true)) {
                $marker = $daysLeft === 0 ? 'H' : 'H-'.$daysLeft;
                $items[] = [
                    'category' => PushMessage::CATEGORY_SLA, 'level' => 'L1', 'event_type' => 'sla_stage_'.strtolower(str_replace('-', '', $marker)),
                    'audience' => 'l1',
                    'title' => ($daysLeft === 0 ? 'Hari ini tenggat ' : $marker.' · tenggat ').$label,
                    'body' => "{$ident} · tahap {$label} harus selesai {$dueDate} (batas {$window}). ".self::STAGE_ACTIONS[$stage],
                    'dedupe' => "sla:{$stageKey}:{$marker}",
                ];
            } elseif ($daysLeft < 0) {
                $late = -$daysLeft;
                $every = max(1, (int) config('push.sla.overdue_repeat_days', 1));
                if (($late - 1) % $every === 0) {
                    $items[] = [
                        'category' => PushMessage::CATEGORY_SLA, 'level' => 'L1', 'event_type' => 'sla_stage_overdue',
                        'audience' => 'l1', 'urgent' => true,
                        'title' => "TERLAMBAT {$late} hari · {$label}",
                        'body' => "{$ident} · tahap {$label} SUDAH TELAT {$late} hari dari tenggat {$dueDate} (batas {$window}). "
                            .'Wajib segera diselesaikan. '.self::STAGE_ACTIONS[$stage].' Catat kendala dan rencana kejar di Kronologi.',
                        'dedupe' => "sla:{$stageKey}:late:".$today->toDateString(),
                    ];
                }
                if ($late >= (int) config('push.sla.escalation.l2_overdue_days', 3)) {
                    $items[] = [
                        'category' => PushMessage::CATEGORY_ESCALATION, 'level' => 'L2', 'event_type' => 'escalation_l2_overdue',
                        'audience' => 'L2',
                        'title' => "Eskalasi L2 · {$label} terlambat {$late} hari",
                        'body' => "{$ident} · tahap {$label} belum selesai sejak tenggat {$dueDate} (batas {$window}). Tetapkan PIC penyelesaian.",
                        'dedupe' => "esc:L2:late:{$stageKey}",
                    ];
                }
            }
        }

        $idleLimit = (int) config('push.sla.escalation.l2_idle_days', 3);
        if ($lop['idle'] !== null && $lop['idle'] >= $idleLimit) {
            $since = $today->subDays($lop['idle'])->toDateString();
            $items[] = [
                'category' => PushMessage::CATEGORY_ESCALATION, 'level' => 'L2', 'event_type' => 'escalation_l2_idle',
                'audience' => 'L2',
                'title' => "Eskalasi L2 · LOP tidak bergerak {$lop['idle']} hari",
                'body' => "{$ident} · tahap {$label} tidak ada pergerakan sejak {$since}. Eskalasi dan tetapkan PIC penyelesaian.",
                'dedupe' => "esc:L2:idle:{$lop['key']}:{$since}",
            ];
        }

        $l3 = (int) ceil($stage1 * (float) config('push.sla.escalation.l3_stage1_ratio', 0.6));
        if ($lop['age'] >= $l3 && in_array($stage, ['inisiasi', 'mos', 'instalasi'], true)) {
            $items[] = [
                'category' => PushMessage::CATEGORY_ESCALATION, 'level' => 'L3', 'event_type' => 'escalation_l3_stage1_60',
                'audience' => 'L3',
                'title' => "Eskalasi L3 · umur H+{$lop['age']}, belum Finishing",
                'body' => "{$ident} · sudah ".((int) round($lop['age'] / $stage1 * 100))."% batas Stage 1 ({$stage1} hari) dan masih di {$label}. Percepatan harian / tambah resource mitra.",
                'dedupe' => "esc:L3:{$lop['key']}",
            ];
        }

        $l4 = (int) ceil($stage1 * (float) config('push.sla.escalation.l4_stage1_ratio', 0.8));
        $l4Items = [
            [$lop['age'] > $stage2, 'stage2', "Eskalasi L4 · lewat Stage 2 ({$stage2} hari)",
                "{$ident} · umur H+{$lop['age']} melewati Stage 2. Dihitung miss kecuali drop dengan BA TSEL & TIF Territory."],
            [$lop['age'] > $stage1, 'stage1', "Eskalasi L4 · lewat Stage 1 ({$stage1} hari)",
                "{$ident} · umur H+{$lop['age']} di {$label}. Kejar Stage 2 (H+{$stage2}) sebagai prioritas utama."],
            [$lop['age'] >= $l4, 'stage1_80', "Eskalasi L4 · umur H+{$lop['age']} (80% Stage 1)",
                "{$ident} · masih di {$label}, sisa ".max(0, $stage1 - $lop['age'])." hari ke batas Stage 1 (H+{$stage1})."],
        ];
        foreach ($l4Items as [$hit, $code, $title, $body]) {
            if ($hit) {
                $items[] = [
                    'category' => PushMessage::CATEGORY_ESCALATION, 'level' => 'L4', 'event_type' => 'escalation_l4_'.$code,
                    'audience' => 'L4', 'title' => $title, 'body' => $body, 'dedupe' => "esc:L4:{$code}:{$lop['key']}",
                ];
                break; // hanya pesan L4 paling berat yang berlaku
            }
        }

        return array_map(fn (array $item) => $item + [
            'stage' => $stage, 'age' => $lop['age'], 'urgent' => false,
            'stage_entered' => $entered?->toDateString(), 'stage_due' => $due?->toDateString(),
        ], $items);
    }

    /**
     * Awal dan tenggat tahap berjalan. Awal = waktu LOP masuk tahap (tidak
     * pernah sebelum Go Deploy); bila histori tidak ada, dipakai awal rencana
     * (Go Deploy + durasi tahap-tahap sebelumnya).
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function stageWindow(array $lop, array $durations): array
    {
        $stage = $lop['stage'];
        if (! array_key_exists($stage, $durations)) {
            return [null, null];
        }

        $entered = $lop['stage_entered'] ?? null;
        if (! $entered instanceof CarbonImmutable) {
            $before = 0;
            foreach (array_keys(self::STAGE_LABELS) as $code) {
                if ($code === $stage) {
                    break;
                }
                $before += (int) ($durations[$code] ?? 0);
            }
            $entered = $lop['start']->addDays($before);
        }
        $entered = $entered->startOfDay()->max($lop['start']);

        return [$entered, $entered->addDays((int) $durations[$stage])];
    }

    /**
     * Waktu masuk tahap SLA saat ini per LOP PT3 dari lop_stage_histories:
     * awal rangkaian histori terakhir yang berada di tahap SLA yang sama.
     * Baris Hold dilewati (Hold tetap dihitung SLA, timer tidak di-reset).
     *
     * @param  list<int>  $lopIds
     * @return array<int, CarbonImmutable>
     */
    private function pt3StageEntries(array $lopIds): array
    {
        if ($lopIds === [] || ! Schema::hasTable('lop_stage_histories')) {
            return [];
        }

        $entries = [];
        DB::table('lop_stage_histories')->whereIntegerInRaw('lop_id', $lopIds)->whereNotNull('entered_at')
            ->orderBy('lop_id')->orderBy('entered_at')->orderBy('id')
            ->get(['lop_id', 'stage_code', 'entered_at'])
            ->groupBy('lop_id')
            ->each(function (Collection $rows, $lopId) use (&$entries) {
                $current = null;
                $entered = null;
                foreach ($rows->reverse() as $row) {
                    if ($row->stage_code === 'hold') {
                        continue;
                    }
                    $stage = self::PT3_STAGE_MAP[$row->stage_code] ?? null;
                    $current ??= $stage;
                    if ($stage === null || $stage !== $current) {
                        break;
                    }
                    $entered = $row->entered_at;
                }
                if ($entered) {
                    $entries[(int) $lopId] = CarbonImmutable::parse($entered);
                }
            });

        return $entries;
    }

    private function deliver(array $lop, array $item): int
    {
        $recipients = $item['audience'] === 'l1'
            ? $this->l1Recipients($lop)
            : $this->levelRecipients($item['audience'], $lop);

        $created = 0;
        foreach ($recipients->groupBy(fn (User $user) => $this->urlFor($user, $lop)) as $url => $users) {
            $created += $this->notifier->notify($users, [
                'category' => $item['category'],
                'event_type' => $item['event_type'],
                'level' => $item['level'],
                'title' => $item['title'],
                'body' => $item['body'],
                'url' => $url,
                'lop_type' => $lop['type'],
                'lop_id' => $lop['id'],
                'dedupe' => $item['dedupe'],
                'payload' => [
                    'stage' => $item['stage'], 'age_days' => $item['age'], 'class' => $lop['class'],
                    'region' => $lop['region'], 'branch' => $lop['branch'], 'go_deploy_at' => $lop['start']->toDateString(),
                    'stage_entered_at' => $item['stage_entered'], 'stage_due_at' => $item['stage_due'], 'urgent' => $item['urgent'],
                ],
            ])->count();
        }

        // Mitra PT3 juga melihat reminder di halaman Notifikasi in-app.
        if (config('push.enabled') && $item['audience'] === 'l1' && $lop['type'] === 'pt3' && $lop['field_user_id'] && $created > 0) {
            $field = $recipients->firstWhere('id_user', $lop['field_user_id']);
            if ($field && $field->role === 'waspang') {
                try {
                    Notification::create([
                        'user_id' => $field->getKey(), 'project_id' => $lop['project_id'], 'type' => 'reminder',
                        'title' => $item['title'], 'message' => $item['body'], 'redirect_url' => $this->urlFor($field, $lop),
                    ]);
                } catch (Throwable $exception) {
                    Log::warning('Notifikasi in-app reminder gagal: '.$exception->getMessage());
                }
            }
        }

        return $created;
    }

    /** @return Collection<int, User> */
    private function l1Recipients(array $lop): Collection
    {
        $ids = array_filter([$lop['field_user_id'], $lop['assigned_by'], $lop['field_user_id'] ? null : $lop['prepared_by']]);
        $users = User::whereIn('id_user', $ids)->get();

        if ($lop['stage'] === 'golive') {
            foreach ((array) config('push.golive_extra_roles', []) as $role) {
                $users = $users->concat($this->scopedRoleUsers([$role], $lop));
            }
        }

        return $users->unique('id_user')->values();
    }

    /** @return Collection<int, User> */
    private function levelRecipients(string $level, array $lop): Collection
    {
        return $this->scopedRoleUsers((array) config("push.levels.{$level}.roles", []), $lop);
    }

    /** User dengan role tertentu yang cakupan wilayahnya mencakup LOP ini. */
    private function scopedRoleUsers(array $roles, array $lop): Collection
    {
        $key = implode(',', $roles);
        $this->roleUsers[$key] ??= $this->notifier->usersWithRoles($roles);

        return $this->roleUsers[$key]->filter(fn (User $user) => $this->canSee($user, $lop))->values();
    }

    private function canSee(User $user, array $lop): bool
    {
        $cacheKey = $user->getKey().':'.$lop['type'];
        if (! isset($this->visible[$cacheKey])) {
            $query = $lop['type'] === 'pt2'
                ? DB::table('pt2_lops as l')->leftJoin('pt2_projects as p', 'p.id_pt2_project', '=', 'l.pt2_project_id')->select('l.id_pt2_lop as id')
                : DB::table('lops as l')->select('l.id_lop as id');
            $this->areaScope->apply($query, $user, 'l', $lop['type'] === 'pt2', $lop['type'] === 'pt2' ? 'p' : null, includeWaspang: true);
            $this->visible[$cacheKey] = $query->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        }

        return isset($this->visible[$cacheKey][$lop['id']]);
    }

    private function urlFor(User $user, array $lop): string
    {
        return match (true) {
            $user->role === 'waspang' && $lop['type'] === 'pt3' => url('/waspang/projects/'.$lop['project_id']),
            in_array($user->role, ['waspang', 'teknisi'], true) => url('/teknisi/pt2/survey/'.$lop['id']),
            $user->role === 'sdi' => url('/sdi/golive'),
            $lop['type'] === 'pt3' && in_array($user->role, ['admin_tif', 'waspang_tif', 'superadmin'], true) => url('/pt3/preparation/lop/'.$lop['id']),
            $lop['type'] === 'pt2' && $user->role === 'waspang_tif' => url('/waspang-tif/pt2/lop/'.$lop['id'].'/timeline'),
            default => url('/approval-center'),
        };
    }

    /**
     * Data aging per kunci "pt3:ID"/"pt2:ID": idle_days (eskalasi L2) serta
     * stage_code + stage_entered_at (awal timer tahap PT2).
     *
     * @return array<string, array{idle: int, stage: string|null, entered: CarbonImmutable|null}>
     */
    private function monitoringRows(): array
    {
        try {
            return app(OperationalMonitoringService::class)->rows(null)
                ->filter(fn (array $row) => ! empty($row['group_key']))
                ->mapWithKeys(fn (array $row) => [$row['group_key'] => [
                    'idle' => (int) $row['idle_days'],
                    'stage' => $row['stage_code'] ?? null,
                    'entered' => ($row['stage_entered_at'] ?? null) ? CarbonImmutable::parse($row['stage_entered_at']) : null,
                ]])
                ->all();
        } catch (Throwable $exception) {
            Log::warning('Data aging untuk reminder SLA tidak tersedia: '.$exception->getMessage());

            return [];
        }
    }

    private function pt3Lops(): Collection
    {
        $nonJava = array_map('strtoupper', (array) config('push.sla.non_java_regions', ['BALNUS']));
        $branchRegion = DB::table('ihld_locations')->pluck('region', 'branch')->mapWithKeys(fn ($region, $branch) => [strtoupper($branch) => strtoupper($region)]);

        return DB::table('lops as l')
            ->join('pt3_preparations as pp', 'pp.lop_id', '=', 'l.id_lop')
            ->leftJoin('lop_ihld_metadata as m', 'm.lop_id', '=', 'l.id_lop')
            ->leftJoin('ihld_locations as il', 'il.id', '=', 'm.ihld_location_id')
            ->where(fn ($q) => $q->whereNull('l.is_golive')->orWhere('l.is_golive', 0))
            ->where(fn ($q) => $q->whereNull('l.status_progress')->orWhereNotIn('l.status_progress', ['golive', 'drop']))
            ->select([
                'l.id_lop', 'l.project_id', 'l.lop_name', 'l.id_ihld', 'l.status_progress', 'l.status_progress_before_hold', 'l.branch',
                'il.region', 'il.branch as ihld_branch', 'pp.district', 'pp.go_deploy_started_at', 'pp.mitra_id', 'pp.assigned_by', 'pp.prepared_by',
            ])
            ->get()
            ->map(function ($row) use ($nonJava, $branchRegion) {
                $branch = strtoupper((string) ($row->ihld_branch ?: $row->district ?: $row->branch));
                $region = strtoupper((string) ($row->region ?: ($branchRegion[$branch] ?? '')));
                $status = $row->status_progress === 'hold' ? $row->status_progress_before_hold : $row->status_progress;

                return [
                    'key' => 'pt3:'.$row->id_lop, 'type' => 'pt3', 'id' => (int) $row->id_lop, 'project_id' => (int) $row->project_id,
                    'name' => (string) ($row->lop_name ?: 'LOP '.$row->id_lop), 'ihld' => $row->id_ihld,
                    'status' => (string) $row->status_progress, 'stage' => self::PT3_STAGE_MAP[$status] ?? null,
                    'class' => in_array($region, $nonJava, true) ? 'pt3_non_jawa' : 'pt3_jawa',
                    'region' => $region ?: null, 'branch' => $branch ?: null,
                    'start' => $row->go_deploy_started_at ? CarbonImmutable::parse($row->go_deploy_started_at)->startOfDay() : null,
                    'field_user_id' => $row->mitra_id ? (int) $row->mitra_id : null,
                    'assigned_by' => $row->assigned_by ? (int) $row->assigned_by : null,
                    'prepared_by' => $row->prepared_by ? (int) $row->prepared_by : null,
                ];
            });
    }

    private function pt2Lops(): Collection
    {
        $assignments = DB::table('pt2_assignments')
            ->select('pt2_lop_id', DB::raw('MIN(created_at) as first_assigned_at'), DB::raw('MAX(id_pt2_assignment) as latest_id'))
            ->groupBy('pt2_lop_id');

        return DB::table('pt2_lops as l')
            ->leftJoin('pt2_projects as p', 'p.id_pt2_project', '=', 'l.pt2_project_id')
            ->leftJoinSub($assignments, 'a', 'a.pt2_lop_id', '=', 'l.id_pt2_lop')
            ->leftJoin('pt2_assignments as pa', 'pa.id_pt2_assignment', '=', 'a.latest_id')
            ->where(fn ($q) => $q->whereNull('l.is_golive')->orWhere('l.is_golive', 0))
            ->where(fn ($q) => $q->whereNull('l.sdi_approval_status')->orWhere('l.sdi_approval_status', '!=', 'approved'))
            ->where(fn ($q) => $q->whereNull('l.status_progress')->orWhereNotIn(DB::raw('LOWER(l.status_progress)'), ['golive', 'drop']))
            ->select([
                'l.id_pt2_lop', 'l.pt2_project_id', 'l.lop_name', 'l.id_ihld', 'l.status_progress', 'l.branch', 'l.created_at',
                'p.branch as project_branch', 'a.first_assigned_at', 'pa.teknisi_id', 'pa.assigned_by',
            ])
            ->get()
            ->map(function ($row) {
                $status = strtolower((string) $row->status_progress);
                $start = $row->first_assigned_at ?: $row->created_at;

                return [
                    'key' => 'pt2:'.$row->id_pt2_lop, 'type' => 'pt2', 'id' => (int) $row->id_pt2_lop, 'project_id' => (int) $row->pt2_project_id,
                    'name' => (string) ($row->lop_name ?: 'LOP '.$row->id_pt2_lop), 'ihld' => $row->id_ihld,
                    'status' => $status, 'stage' => self::PT2_STAGE_MAP[$status] ?? null,
                    'class' => 'pt2', 'region' => null, 'branch' => strtoupper((string) ($row->branch ?: $row->project_branch)) ?: null,
                    'start' => $start ? CarbonImmutable::parse($start)->startOfDay() : null,
                    'field_user_id' => $row->teknisi_id ? (int) $row->teknisi_id : null,
                    'assigned_by' => $row->assigned_by ? (int) $row->assigned_by : null,
                    'prepared_by' => null,
                ];
            });
    }
}
