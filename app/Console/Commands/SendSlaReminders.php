<?php

namespace App\Console\Commands;

use App\Services\Push\SlaReminderPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Reminder SLA Time to Deploy + eskalasi L1–L4 (lihat SlaReminderPlanner).
 * Aman dijalankan berkali-kali: setiap pesan memakai dedupe key.
 */
class SendSlaReminders extends Command
{
    protected $signature = 'push:sla-reminders
        {--dry-run : Tampilkan rencana tanpa mencatat/mengirim}
        {--date= : Simulasikan tanggal tertentu (YYYY-MM-DD)}
        {--lop= : Hanya satu LOP, contoh pt3:123 atau pt2:45}';

    protected $description = 'Kirim reminder SLA tahap (H-3, H-1, H, >H) dan eskalasi L2–L4 sebagai push notification';

    public function handle(SlaReminderPlanner $planner): int
    {
        $date = $this->option('date') ? CarbonImmutable::parse($this->option('date')) : CarbonImmutable::now();
        $dryRun = (bool) $this->option('dry-run');

        $result = $planner->run($date, $dryRun, $this->option('lop') ?: null);

        $this->info(sprintf('%s · %d LOP aktif · %d reminder terencana%s',
            $date->toDateString(), $result['lops'], count($result['planned']),
            $dryRun ? ' (dry-run)' : ' · '.$result['created'].' pesan baru dicatat'));

        if ($result['planned'] !== []) {
            $this->table(['LOP', 'Level', 'Event', 'Judul'], array_map(fn (array $item) => [
                $item['lop'], $item['level'], $item['event_type'], $item['title'],
            ], array_slice($result['planned'], 0, $this->output->isVerbose() ? 1000 : 40)));
        }
        if ($this->output->isVerbose() && $result['skipped'] !== []) {
            $this->line('Dilewati:');
            foreach ($result['skipped'] as $line) {
                $this->line('  - '.$line);
            }
        }

        return self::SUCCESS;
    }
}
