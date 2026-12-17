<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Hasil kirim satu push ke satu perangkat. status: sent | failed | invalid_token */
class PushDelivery extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'push_message_id', 'push_device_id', 'status', 'http_status', 'provider_message_id', 'error', 'attempted_at',
    ];

    protected function casts(): array
    {
        return ['attempted_at' => 'datetime'];
    }

    public function prunable(): Builder
    {
        return static::where('attempted_at', '<', now()->subDays((int) config('push.retention_days', 180)));
    }

    public function device()
    {
        return $this->belongsTo(PushDevice::class, 'push_device_id');
    }
}
