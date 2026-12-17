<?php

namespace App\Services\Push;

use App\Models\Notification;
use App\Models\PushMessage;
use App\Models\TelegramWebhookEvent;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push untuk "segala task": menumpang pada dua sumber event yang sudah ada
 * supaya tidak perlu menyisipkan kode di setiap controller.
 *
 * 1. Event bus TelegramWebhookEventService (penugasan LOP, eviden ditolak,
 *    tahap siap direview, verifikasi SDI, GoLive, reminder Kurva-S).
 * 2. Notifikasi in-app (eviden disetujui, siap Uji Terima, kendala) — hanya
 *    tipe yang tidak punya event bus, agar tidak ganda.
 */
class TaskPushNotifications
{
    /** Tipe notifikasi in-app yang sudah diwakili event bus (dilewati). */
    private const NOTIFICATION_TYPES_COVERED_BY_EVENTS = ['new_order', 'reject', 'reminder'];

    public function __construct(private readonly PushNotifier $notifier) {}

    public function fromWebhookEvent(TelegramWebhookEvent $event): void
    {
        $this->safely(fn () => $this->pushWebhookEvent($event), 'webhook_event:'.$event->getKey());
    }

    public function fromNotification(Notification $notification): void
    {
        $this->safely(fn () => $this->pushNotification($notification), 'notification:'.$notification->getKey());
    }

    private function safely(callable $callback, string $context): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            Log::warning('Push tugas gagal dibuat ('.$context.'): '.$exception->getMessage());
        }
    }

    private function pushWebhookEvent(TelegramWebhookEvent $event): void
    {
        $payload = (array) ($event->payload ?? []);
        $isPt2 = (bool) ($payload['is_pt2'] ?? (($payload['flow'] ?? null) === 'pt2'));
        $lopType = $isPt2 ? 'pt2' : ($event->lop_id || $event->project_id ? 'pt3' : null);

        $recipients = $event->recipient_type === 'user'
            ? collect([$event->recipient_user_id])->filter()
            : $this->notifier->usersWithRoles(array_filter([(string) $event->recipient_role]));

        $this->notifier->notify($recipients, [
            'category' => PushMessage::CATEGORY_TASK,
            'event_type' => (string) $event->event_type,
            'title' => $this->titleFor($event),
            'body' => (string) $event->message,
            'url' => $this->urlFor($event, $isPt2),
            'lop_type' => $lopType,
            'lop_id' => $event->lop_id ? (int) $event->lop_id : null,
            'dedupe' => 'event:'.$event->getKey(),
            'payload' => ['source' => 'webhook_event', 'webhook_event_id' => $event->getKey(), 'project_id' => $event->project_id],
        ]);
    }

    private function pushNotification(Notification $notification): void
    {
        if (in_array($notification->type, self::NOTIFICATION_TYPES_COVERED_BY_EVENTS, true)) {
            return;
        }

        $this->notifier->notify([$notification->user_id], [
            'category' => PushMessage::CATEGORY_TASK,
            'event_type' => 'notification_'.$notification->type,
            'title' => (string) ($notification->title ?: 'IMPACT'),
            'body' => (string) $notification->message,
            'url' => $notification->redirect_url ?: $this->defaultUrlFor($notification->user_id),
            'dedupe' => 'notification:'.$notification->getKey(),
            'payload' => ['source' => 'notification', 'notification_id' => $notification->getKey(), 'project_id' => $notification->project_id],
        ]);
    }

    private function titleFor(TelegramWebhookEvent $event): string
    {
        return match ($event->event_type) {
            'project_assigned' => 'LOP baru ditugaskan',
            'evidence_rejected' => 'Eviden ditolak — perlu diperbaiki',
            'stage_review_requested' => 'Eviden siap direview',
            'sdi_verification_requested' => 'LOP siap verifikasi GoLive',
            'project_golive' => 'LOP sudah GoLive',
            'project_stale_reminder' => 'Pengingat tenggat tahap',
            default => (string) ($event->title ?: 'IMPACT'),
        };
    }

    private function urlFor(TelegramWebhookEvent $event, bool $isPt2): string
    {
        $recipientRole = $event->recipient_type === 'user'
            ? User::find($event->recipient_user_id)?->role
            : $event->recipient_role;

        if (in_array($recipientRole, ['waspang', 'teknisi'], true)) {
            if ($event->event_type === 'project_golive') {
                return $isPt2 || $recipientRole === 'teknisi'
                    ? url('/teknisi/pt2/inbox')
                    : url('/waspang/ready-ut');
            }
            if (($isPt2 || $recipientRole === 'teknisi') && $event->lop_id) {
                return url('/teknisi/pt2/survey/'.$event->lop_id);
            }
            if ($event->project_id) {
                return url('/waspang/projects/'.$event->project_id);
            }

            return url('/dashboard');
        }

        return match ($recipientRole) {
            'sdi' => url('/sdi/golive'),
            default => url('/approval-center'),
        };
    }

    private function defaultUrlFor(?int $userId): string
    {
        $role = $userId ? User::find($userId)?->role : null;

        return match ($role) {
            'waspang' => url('/waspang/notifications'),
            'teknisi' => url('/teknisi/pt2/inbox'),
            default => url('/dashboard'),
        };
    }
}
