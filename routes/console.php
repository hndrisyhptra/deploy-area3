<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('imports:cleanup --days=30')
    ->dailyAt('02:00');

// Tanda terima idempotensi antrean eviden HP (lebih dari 90 hari).
Schedule::command('model:prune', ['--model' => [\App\Models\EvidenceUploadReceipt::class]])
    ->dailyAt('02:15');

// Push reminder SLA Time to Deploy (H-3, H-1, H, >H) + eskalasi L1–L4.
Schedule::command('push:sla-reminders')
    ->dailyAt(config('push.sla.run_at', '07:00'))
    ->withoutOverlapping();

// Log push notification (lebih dari push.retention_days).
Schedule::command('model:prune', ['--model' => [\App\Models\PushMessage::class, \App\Models\PushDelivery::class]])
    ->dailyAt('02:30');

// Reminder PT3 berdasarkan due date milestone Kurva-S.
Schedule::command('webhook:publish-stale-project-reminders --grace-days=0')
    ->dailyAt('08:00');
