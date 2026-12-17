<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Perangkat/browser yang mengizinkan push (token FCM). */
class PushDevice extends Model
{
    protected $fillable = [
        'user_id', 'token', 'token_hash', 'platform', 'standalone', 'user_agent',
        'last_seen_at', 'last_success_at', 'revoked_at', 'revoked_reason',
    ];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'standalone' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_success_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id_user');
    }
}
