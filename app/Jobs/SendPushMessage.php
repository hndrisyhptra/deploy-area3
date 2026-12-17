<?php

namespace App\Jobs;

use App\Models\PushDelivery;
use App\Models\PushDevice;
use App\Models\PushMessage;
use App\Services\Push\FcmClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

/**
 * Kirim satu PushMessage ke semua perangkat aktif penerima lewat FCM.
 * Hasil tiap perangkat dicatat di push_deliveries. Token tidak valid
 * dicabut; kegagalan sementara (jaringan, 429, 5xx) diulang oleh antrean
 * tanpa mengirim ganda ke perangkat yang sudah berhasil.
 */
class SendPushMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [30, 120, 600];

    public int $timeout = 120;

    public function __construct(public int $messageId) {}

    public function handle(FcmClient $fcm): void
    {
        $message = PushMessage::find($this->messageId);
        if ($message === null || in_array($message->status, ['sent', 'disabled'], true)) {
            return;
        }

        if (! config('push.enabled')) {
            $message->forceFill(['status' => 'disabled', 'last_error' => 'PUSH_ENABLED=false (dry-run, tidak dikirim).'])->save();

            return;
        }

        $devices = PushDevice::active()->where('user_id', $message->user_id)->get();
        $message->attempts = min(255, $message->attempts + 1);

        if ($devices->isEmpty()) {
            $message->forceFill(['status' => 'no_device', 'devices_total' => 0, 'devices_sent' => 0,
                'last_error' => 'Penerima belum mengaktifkan notifikasi di perangkat mana pun.'])->save();

            return;
        }

        if (! $fcm->configured()) {
            $message->forceFill(['status' => 'failed', 'devices_total' => $devices->count(),
                'last_error' => 'Firebase belum dikonfigurasi (project id / service account).'])->save();

            return;
        }

        $alreadySent = PushDelivery::where('push_message_id', $message->getKey())
            ->where('status', 'sent')->pluck('push_device_id')->all();

        $data = [
            'id' => (string) $message->getKey(),
            'title' => $message->title,
            'body' => $message->body,
            'url' => route('pwa.push.open', $message),
            'tag' => $message->lop_type && $message->lop_id
                ? "{$message->category}-{$message->lop_type}-{$message->lop_id}"
                : 'impact-'.$message->getKey(),
            'category' => $message->category,
            'level' => $message->level,
            'urgent' => ($message->level === 'L4' || ! empty($message->payload['urgent'])) ? '1' : '0',
        ];

        $retry = [];
        $lastError = null;
        foreach ($devices as $device) {
            if (in_array($device->getKey(), $alreadySent, true)) {
                continue;
            }

            $result = $fcm->send($device->token, $data, $data['url']);
            PushDelivery::create([
                'push_message_id' => $message->getKey(),
                'push_device_id' => $device->getKey(),
                'status' => $result['status'] === 'sent' ? 'sent' : ($result['status'] === 'invalid_token' ? 'invalid_token' : 'failed'),
                'http_status' => $result['http_status'],
                'provider_message_id' => $result['message_id'] ? mb_substr($result['message_id'], 0, 190) : null,
                'error' => $result['error'] ? mb_substr($result['error'], 0, 500) : null,
                'attempted_at' => now(),
            ]);

            if ($result['status'] === 'sent') {
                $device->forceFill(['last_success_at' => now()])->save();
            } elseif ($result['status'] === 'invalid_token') {
                $device->forceFill(['revoked_at' => now(), 'revoked_reason' => 'FCM: '.mb_substr((string) $result['error'], 0, 100)])->save();
            } else {
                $lastError = $result['error'];
                if ($result['status'] === 'retry') {
                    $retry[] = $device->getKey();
                }
            }
        }

        $sent = PushDelivery::where('push_message_id', $message->getKey())->where('status', 'sent')
            ->distinct()->count('push_device_id');
        $total = $devices->count();

        $message->forceFill([
            'devices_total' => $total,
            'devices_sent' => $sent,
            'status' => $sent >= $total ? 'sent' : ($sent > 0 ? 'partial' : 'failed'),
            'sent_at' => $sent > 0 ? ($message->sent_at ?? now()) : $message->sent_at,
            'last_error' => $sent >= $total ? null : ($lastError ?? 'Sebagian perangkat tidak valid.'),
        ])->save();

        if ($retry !== [] && $this->attempts() < $this->tries) {
            throw new RuntimeException('Push '.$message->getKey().' diulang: '.$lastError);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $message = PushMessage::find($this->messageId);
        if ($message && ! in_array($message->status, ['sent', 'partial', 'disabled', 'no_device'], true)) {
            $message->forceFill(['status' => 'failed', 'last_error' => mb_substr((string) $exception?->getMessage(), 0, 500)])->save();
        }
    }
}
