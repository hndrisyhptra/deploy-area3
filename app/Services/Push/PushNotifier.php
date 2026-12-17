<?php

namespace App\Services\Push;

use App\Jobs\SendPushMessage;
use App\Models\PushMessage;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Titik tunggal pembuatan push: catat satu PushMessage per penerima lalu
 * antrekan pengiriman setelah transaksi commit. Kegagalan push tidak boleh
 * menggagalkan alur bisnis, jadi semua error hanya dicatat.
 */
class PushNotifier
{
    /**
     * @param  iterable<int|User>  $recipients  user id atau model User
     * @param  array{category: string, event_type: string, title: string, body: string, url?: ?string,
     *                level?: ?string, lop_type?: ?string, lop_id?: ?int, dedupe?: ?string, payload?: array}  $message
     * @return Collection<int, PushMessage> pesan yang baru dibuat (duplikat dilewati)
     */
    public function notify(iterable $recipients, array $message): Collection
    {
        $created = collect();

        try {
            $userIds = collect($recipients)
                ->map(fn ($recipient) => $recipient instanceof User ? (int) $recipient->getKey() : (int) $recipient)
                ->filter()
                ->unique()
                ->values();

            $enabled = (bool) config('push.enabled');

            foreach ($userIds as $userId) {
                $dedupe = isset($message['dedupe']) && $message['dedupe'] !== ''
                    ? mb_substr($message['dedupe'].':u'.$userId, 0, 190)
                    : null;

                try {
                    $push = PushMessage::create([
                        'user_id' => $userId,
                        'category' => $message['category'],
                        'event_type' => mb_substr($message['event_type'], 0, 60),
                        'level' => $message['level'] ?? null,
                        'title' => mb_substr($message['title'], 0, 160),
                        'body' => mb_substr($message['body'], 0, 500),
                        'url' => isset($message['url']) ? mb_substr((string) $message['url'], 0, 500) : null,
                        'lop_type' => $message['lop_type'] ?? null,
                        'lop_id' => $message['lop_id'] ?? null,
                        'dedupe_key' => $dedupe,
                        'payload' => $message['payload'] ?? null,
                        'status' => $enabled ? 'pending' : 'disabled',
                        'last_error' => $enabled ? null : 'PUSH_ENABLED=false (dry-run, tidak dikirim).',
                    ]);
                } catch (UniqueConstraintViolationException) {
                    continue; // sudah pernah dibuat (reminder harian dijalankan ulang)
                }

                $created->push($push);
                if ($enabled) {
                    SendPushMessage::dispatch($push->getKey())->onQueue(config('push.queue', 'default'))->afterCommit();
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Push notification gagal dicatat: '.$exception->getMessage(), ['event' => $message['event_type'] ?? null]);
        }

        return $created;
    }

    /** User aktif dengan salah satu role (untuk event bertarget role). */
    public function usersWithRoles(array $roles): Collection
    {
        if ($roles === []) {
            return collect();
        }

        return User::query()
            ->roleCode($roles)
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', 'active'))
            ->get();
    }
}
