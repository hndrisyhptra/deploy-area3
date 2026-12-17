<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu notifikasi untuk satu penerima — sekaligus log yang dipantau.
 *
 * status: pending | sent | partial | failed | no_device | disabled
 */
class PushMessage extends Model
{
    use MassPrunable;

    public const CATEGORY_TASK = 'task';

    public const CATEGORY_SLA = 'sla';

    public const CATEGORY_ESCALATION = 'escalation';

    public const CATEGORY_TEST = 'test';

    public const STATUSES = ['pending', 'sent', 'partial', 'failed', 'no_device', 'disabled'];

    protected $fillable = [
        'user_id', 'category', 'event_type', 'level', 'title', 'body', 'url', 'lop_type', 'lop_id',
        'dedupe_key', 'payload', 'status', 'devices_total', 'devices_sent', 'attempts', 'last_error',
        'sent_at', 'opened_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'datetime',
            'opened_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id_user');
    }

    public function deliveries()
    {
        return $this->hasMany(PushDelivery::class)->latest('attempted_at');
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays((int) config('push.retention_days', 180)));
    }
}
