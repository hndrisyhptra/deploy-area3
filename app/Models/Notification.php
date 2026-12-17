<?php

namespace App\Models;

use App\Services\Push\TaskPushNotifications;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $primaryKey = 'id_notification';

    protected static function booted(): void
    {
        // Notifikasi in-app juga dikirim sebagai push (lihat TaskPushNotifications).
        static::created(fn (Notification $notification) => app(TaskPushNotifications::class)->fromNotification($notification));
    }

    protected $fillable = [
        'user_id',
        'project_id',
        'type',
        'title',
        'message',
        'redirect_url',
        'is_read',
        'read_at',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}