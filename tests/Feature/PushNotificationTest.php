<?php

namespace Tests\Feature;

use App\Jobs\SendPushMessage;
use App\Models\Notification;
use App\Models\PushDevice;
use App\Models\PushMessage;
use App\Models\User;
use App\Services\Push\FcmClient;
use App\Services\Push\PushNotifier;
use App\Services\TelegramWebhookEventService;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::unprepared(<<<'SQL'
            CREATE TABLE roles (id_roles INTEGER PRIMARY KEY, code TEXT UNIQUE, name TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO roles (id_roles, code, name) VALUES (1, 'waspang', 'Mitra'), (2, 'superadmin', 'Superadmin'), (3, 'pm', 'PM'), (4, 'sdi', 'SDI');
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, name TEXT, username TEXT, nik TEXT, role TEXT, role_id INTEGER,
                status TEXT, remember_token TEXT, location_scope TEXT, last_activity_at TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO users (id_user, name, username, role_id, status) VALUES
                (7, 'Mitra Uji', 'mitra', 1, 'active'), (9, 'Super Admin', 'super', 2, 'active'),
                (11, 'PM Satu', 'pm1', 3, 'active'), (12, 'PM Dua', 'pm2', 3, 'active'), (13, 'PM Nonaktif', 'pm3', 3, 'inactive');
            CREATE TABLE notifications (id_notification INTEGER PRIMARY KEY, user_id INTEGER, project_id INTEGER, type TEXT,
                title TEXT, message TEXT, redirect_url TEXT, is_read BOOL DEFAULT 0, read_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE telegram_webhook_events (id_tele_webhook INTEGER PRIMARY KEY, event_type TEXT, recipient_type TEXT,
                recipient_user_id INTEGER, recipient_role TEXT, project_id INTEGER, lop_id INTEGER, title TEXT, message TEXT,
                payload TEXT, status TEXT, delivered_at TEXT, pushed_at TEXT, push_attempts INTEGER DEFAULT 0, push_error TEXT,
                created_at TEXT, updated_at TEXT);
        SQL);
        (require database_path('migrations/2026_12_17_120000_create_push_notification_tables.php'))->up();
    }

    private function device(int $userId = 7, string $token = 'token-mitra-0000000000000000'): PushDevice
    {
        return PushDevice::create(['user_id' => $userId, 'token' => $token, 'token_hash' => PushDevice::hashToken($token)]);
    }

    public function test_dry_run_records_messages_without_dispatching(): void
    {
        Queue::fake();
        config(['push.enabled' => false]);

        $created = app(PushNotifier::class)->notify([7], [
            'category' => 'sla', 'event_type' => 'sla_stage_h3', 'level' => 'L1', 'title' => 'H-3', 'body' => 'Isi', 'dedupe' => 'sla:pt3:1:mos:H-3',
        ]);

        $this->assertSame('disabled', $created->first()->status);
        Queue::assertNothingPushed();
    }

    public function test_dedupe_key_prevents_duplicates_and_enabled_push_is_queued(): void
    {
        Queue::fake();
        config(['push.enabled' => true]);
        $message = ['category' => 'sla', 'event_type' => 'sla_stage_h', 'title' => 'H', 'body' => 'Isi', 'dedupe' => 'sla:pt3:1:mos:H'];

        $this->assertCount(1, app(PushNotifier::class)->notify([7], $message));
        $this->assertCount(0, app(PushNotifier::class)->notify([7], $message));
        $this->assertSame(1, PushMessage::count());
        Queue::assertPushed(SendPushMessage::class, 1);
    }

    public function test_webhook_event_to_user_and_role_becomes_push(): void
    {
        Queue::fake();
        config(['push.enabled' => false]);

        TelegramWebhookEventService::publishToUser(User::find(7), 'evidence_rejected', 'Eviden direject', 'Foto buram, ulangi.', [], ['project_id' => 5]);
        TelegramWebhookEventService::publishToRole('pm', 'project_stale_reminder', 'Reminder', 'LOP lewat tenggat');

        $mitra = PushMessage::where('user_id', 7)->first();
        $this->assertSame('Eviden ditolak — perlu diperbaiki', $mitra->title);
        $this->assertSame(url('/waspang/projects/5'), $mitra->url);
        $this->assertEqualsCanonicalizing([11, 12], PushMessage::where('event_type', 'project_stale_reminder')->pluck('user_id')->all());
    }

    public function test_in_app_notifications_push_only_types_without_event(): void
    {
        config(['push.enabled' => false]);

        Notification::create(['user_id' => 7, 'type' => 'approved', 'title' => 'Eviden disetujui', 'message' => 'OK', 'redirect_url' => '/waspang/projects/5']);
        Notification::create(['user_id' => 7, 'type' => 'new_order', 'title' => 'LOP baru', 'message' => 'Diwakili event bus']);

        $this->assertSame(['notification_approved'], PushMessage::pluck('event_type')->all());
    }

    public function test_job_sends_to_devices_and_revokes_invalid_tokens(): void
    {
        config(['push.enabled' => true]);
        $good = $this->device(7, 'token-baik-00000000000000000000');
        $bad = $this->device(7, 'token-basi-00000000000000000000');
        $message = PushMessage::create(['user_id' => 7, 'category' => 'task', 'event_type' => 'x', 'title' => 'T', 'body' => 'B', 'status' => 'pending']);

        $fcm = new class extends FcmClient
        {
            public function configured(): bool
            {
                return true;
            }

            public function send(string $token, array $data, ?string $link = null): array
            {
                return str_contains($token, 'basi')
                    ? ['status' => 'invalid_token', 'http_status' => 404, 'message_id' => null, 'error' => 'UNREGISTERED']
                    : ['status' => 'sent', 'http_status' => 200, 'message_id' => 'projects/p/messages/1', 'error' => null];
            }
        };

        (new SendPushMessage($message->id))->handle($fcm);

        $message->refresh();
        $this->assertSame('partial', $message->status);
        $this->assertSame(1, $message->devices_sent);
        $this->assertNotNull($bad->fresh()->revoked_at);
        $this->assertNull($good->fresh()->revoked_at);
        $this->assertDatabaseHas('push_deliveries', ['push_device_id' => $bad->id, 'status' => 'invalid_token', 'http_status' => 404]);
    }

    public function test_job_retries_transient_failures_without_resending_successes(): void
    {
        config(['push.enabled' => true]);
        $this->device(7, 'token-a-0000000000000000000000');
        $this->device(7, 'token-b-0000000000000000000000');
        $message = PushMessage::create(['user_id' => 7, 'category' => 'task', 'event_type' => 'x', 'title' => 'T', 'body' => 'B', 'status' => 'pending']);

        $fcm = new class extends FcmClient
        {
            public array $calls = [];

            public bool $down = true;

            public function configured(): bool
            {
                return true;
            }

            public function send(string $token, array $data, ?string $link = null): array
            {
                $this->calls[] = $token;
                if (str_contains($token, 'token-b') && $this->down) {
                    return ['status' => 'retry', 'http_status' => 503, 'message_id' => null, 'error' => 'UNAVAILABLE'];
                }

                return ['status' => 'sent', 'http_status' => 200, 'message_id' => 'm', 'error' => null];
            }
        };

        try {
            (new SendPushMessage($message->id))->handle($fcm);
            $this->fail('Seharusnya dilempar untuk diulang.');
        } catch (RuntimeException) {
            $this->assertSame('partial', $message->fresh()->status);
        }

        $fcm->down = false;
        $fcm->calls = [];
        (new SendPushMessage($message->id))->handle($fcm);

        $this->assertSame(['token-b-0000000000000000000000'], $fcm->calls);
        $this->assertSame('sent', $message->fresh()->status);
    }

    public function test_job_marks_no_device_when_user_has_not_enabled_push(): void
    {
        config(['push.enabled' => true]);
        $message = PushMessage::create(['user_id' => 7, 'category' => 'task', 'event_type' => 'x', 'title' => 'T', 'body' => 'B', 'status' => 'pending']);

        (new SendPushMessage($message->id))->handle(app(FcmClient::class));

        $this->assertSame('no_device', $message->fresh()->status);
    }

    public function test_fcm_client_signs_jwt_and_maps_errors(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        config([
            'push.firebase.project_id' => 'impact-test',
            'push.firebase.credentials_base64' => base64_encode(json_encode([
                'client_email' => 'fcm@impact-test.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token',
            ])),
        ]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['name' => 'projects/impact-test/messages/123'])
                ->push(['error' => ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                ->push(['error' => ['status' => 'UNAVAILABLE', 'message' => 'try later']], 503),
        ]);

        $fcm = app(FcmClient::class);
        $this->assertTrue($fcm->configured());
        $this->assertSame('sent', $fcm->send('tok', ['title' => 'A'])['status']);
        $this->assertSame('invalid_token', $fcm->send('tok', ['title' => 'A'])['status']);
        $this->assertSame('retry', $fcm->send('tok', ['title' => 'A'])['status']);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'oauth2')) {
                return $request->hasHeader('Authorization', 'Bearer ya29.token')
                    && $request['message']['token'] === 'tok'
                    && $request['message']['data']['title'] === 'A';
            }
            [$header, $claims] = array_map(fn ($part) => json_decode(base64_decode(strtr($part, '-_', '+/')), true), array_slice(explode('.', $request['assertion']), 0, 2));

            return $header['alg'] === 'RS256' && $claims['scope'] === 'https://www.googleapis.com/auth/firebase.messaging';
        });
    }

    public function test_device_registration_open_tracking_and_log_page(): void
    {
        config(['push.enabled' => false]);
        $mitra = User::find(7);

        $this->actingAs($mitra)->postJson('/pwa/push/devices', ['token' => str_repeat('a', 40), 'platform' => 'android', 'standalone' => true])
            ->assertOk()->assertJson(['devices' => 1]);
        // Token yang sama berpindah akun (login akun lain di HP yang sama).
        $this->actingAs(User::find(9))->postJson('/pwa/push/devices', ['token' => str_repeat('a', 40)])->assertOk();
        $this->assertSame(9, PushDevice::first()->user_id);

        $this->actingAs(User::find(9))->deleteJson('/pwa/push/devices', ['token' => str_repeat('a', 40)])->assertOk();
        $this->assertNotNull(PushDevice::first()->revoked_at);

        $this->actingAs($mitra)->postJson('/pwa/push/test')->assertOk()->assertJson(['status' => 'disabled']);
        $message = PushMessage::where('user_id', 7)->first();

        $this->actingAs(User::find(9))->get("/pwa/push/{$message->id}/open")->assertNotFound();
        $this->actingAs($mitra)->get("/pwa/push/{$message->id}/open")->assertRedirect(url('/dashboard'));
        $this->assertNotNull($message->fresh()->opened_at);

        $this->actingAs($mitra)->get('/admin/push-log')->assertForbidden();
        $this->actingAs(User::find(9))->get('/admin/push-log')->assertOk()
            ->assertSee('Log Push Notification')->assertSee('Dry-run')->assertSee('Tes notifikasi IMPACT');
    }

    public function test_page_config_marks_notification_permission_required_for_field_and_escalation_roles(): void
    {
        config([
            'push.firebase' => ['api_key' => 'web-key', 'project_id' => 'impact-uji', 'messaging_sender_id' => '1', 'app_id' => '1:1:web:1', 'vapid_public_key' => 'BKey'],
            'push.required_roles' => ['waspang', 'sdi'],
        ]);
        $pushConfig = function (int $userId): array {
            $this->actingAs(User::find($userId));
            preg_match('/window\.__impactPush = (\{.*?\});/', Blade::render('<x-pwa-head />'), $match);

            return json_decode($match[1], true);
        };

        config(['push.enabled' => true]);
        $this->assertTrue($pushConfig(7)['required'], 'Mitra wajib mengizinkan notifikasi.');
        $this->assertFalse($pushConfig(9)['required'], 'Superadmin tidak dikunci.');
        $this->assertSame(url('/logout'), $pushConfig(7)['logoutUrl']);

        config(['push.enabled' => false]);
        $this->assertFalse($pushConfig(7)['required'], 'Mode dry-run tidak mengunci layar.');
    }

    public function test_admin_can_send_test_push_to_a_user_from_user_management(): void
    {
        config(['push.enabled' => true]);
        Queue::fake();

        $this->actingAs(User::find(9))->post('/admin/users/7/push-test')
            ->assertRedirect()->assertSessionHas('error', fn ($text) => str_contains($text, 'belum mengaktifkan notifikasi'));
        $this->assertSame('admin_test', PushMessage::where('user_id', 7)->value('event_type'));

        $this->device();
        $this->actingAs(User::find(9))->post('/admin/users/7/push-test')
            ->assertSessionHas('success', fn ($text) => str_contains($text, '1 perangkat'));
        $this->assertSame(2, PushMessage::where('user_id', 7)->count());
        Queue::assertPushed(SendPushMessage::class, 2);

        // Selain superadmin/officer tidak boleh memakai tombol ini.
        $this->actingAs(User::find(7))->post('/admin/users/7/push-test')->assertForbidden();
    }
}
