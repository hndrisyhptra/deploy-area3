<?php

namespace Tests\Feature;

use App\Http\Middleware\IdempotentEvidenceUpload;
use App\Models\EvidenceUploadReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class IdempotentEvidenceUploadTest extends TestCase
{
    public static int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        self::$calls = 0;

        DB::unprepared(<<<'SQL'
            CREATE TABLE users (id_user INTEGER PRIMARY KEY, name TEXT, username TEXT, role TEXT, role_id INTEGER,
                status TEXT, last_activity_at TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO users (id_user, name, username, role, status) VALUES (7, 'Mitra Uji', 'mitra', 'waspang', 'active');
            INSERT INTO users (id_user, name, username, role, status) VALUES (8, 'Mitra Lain', 'mitra2', 'waspang', 'active');
        SQL);
        (require database_path('migrations/2026_12_17_100000_create_evidence_upload_receipts_table.php'))->up();

        $count = function () {
            self::$calls++;
        };
        Route::middleware(['web', 'auth', 'evidence.queue'])->group(function () use ($count) {
            Route::post('/_test/queue/json', function () use ($count) {
                $count();

                return response()->json(['message' => 'Eviden tersimpan.', 'call' => self::$calls]);
            });
            Route::post('/_test/queue/redirect-success', function () use ($count) {
                $count();

                return redirect('/teknisi/pt2/survey/1/step2')->with('success', 'Eviden Instalasi berhasil diupload!');
            });
            Route::post('/_test/queue/redirect-error', function () use ($count) {
                $count();

                return back()->with('error', 'Gagal mengupload eviden. Pastikan foto sudah dipilih.');
            });
            Route::post('/_test/queue/validation', function () use ($count) {
                $count();
                request()->validate(['boq_item_id' => 'required']);
            });
            Route::post('/_test/queue/boom', function () use ($count) {
                $count();
                throw new RuntimeException('Penyimpanan sementara gagal');
            });
        });
    }

    private function user(int $id = 7): User
    {
        return User::findOrFail($id);
    }

    private function queued(string $uri, ?string $key = null, int $userId = 7)
    {
        return $this->actingAs($this->user($userId))->withHeaders([
            'Accept' => 'application/json',
            IdempotentEvidenceUpload::HEADER => $key ?? (string) Str::uuid(),
        ])->post($uri);
    }

    public function test_requests_without_key_run_as_before(): void
    {
        $this->actingAs($this->user())->from('/waspang/projects/1/instalasi')
            ->post('/_test/queue/redirect-success')
            ->assertRedirect('/teknisi/pt2/survey/1/step2');

        $this->assertSame(1, self::$calls);
        $this->assertSame(0, EvidenceUploadReceipt::count());
    }

    public function test_replaying_the_same_key_returns_stored_result_without_running_again(): void
    {
        $key = (string) Str::uuid();

        $this->queued('/_test/queue/json', $key)->assertOk()->assertJson(['message' => 'Eviden tersimpan.', 'call' => 1]);
        $this->queued('/_test/queue/json', $key)->assertOk()
            ->assertHeader('X-Idempotent-Replay', '1')
            ->assertJson(['message' => 'Eviden tersimpan.', 'call' => 1]);

        $this->assertSame(1, self::$calls);
        $this->assertDatabaseHas('evidence_upload_receipts', [
            'user_id' => 7, 'idempotency_key' => strtolower($key), 'status' => 'completed', 'response_status' => 200,
        ]);
    }

    public function test_keys_are_scoped_per_user(): void
    {
        $key = (string) Str::uuid();

        $this->queued('/_test/queue/json', $key, 7)->assertOk();
        $this->queued('/_test/queue/json', $key, 8)->assertOk();

        $this->assertSame(2, self::$calls);
    }

    public function test_successful_redirect_becomes_json_with_message_and_target(): void
    {
        $this->queued('/_test/queue/redirect-success')
            ->assertOk()
            ->assertJson([
                'message' => 'Eviden Instalasi berhasil diupload!',
                'redirect' => url('/teknisi/pt2/survey/1/step2'),
            ]);
    }

    public function test_redirect_with_error_flash_becomes_422_and_is_not_rerun(): void
    {
        $key = (string) Str::uuid();

        $this->queued('/_test/queue/redirect-error', $key)
            ->assertStatus(422)
            ->assertJson(['message' => 'Gagal mengupload eviden. Pastikan foto sudah dipilih.']);
        $this->queued('/_test/queue/redirect-error', $key)->assertStatus(422);

        $this->assertSame(1, self::$calls);
    }

    public function test_validation_errors_are_returned_as_json(): void
    {
        $this->queued('/_test/queue/validation')
            ->assertStatus(422)
            ->assertJsonValidationErrors('boq_item_id');
    }

    public function test_server_error_releases_the_key_so_the_phone_can_retry(): void
    {
        $this->withoutExceptionHandling();
        $key = (string) Str::uuid();

        try {
            $this->queued('/_test/queue/boom', $key);
            $this->fail('Exception diharapkan.');
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertSame(0, EvidenceUploadReceipt::count());
        $this->assertSame(1, self::$calls);
    }

    public function test_in_progress_key_returns_409_and_stale_lock_is_taken_over(): void
    {
        $key = (string) Str::uuid();
        EvidenceUploadReceipt::create([
            'user_id' => 7, 'idempotency_key' => $key, 'status' => 'processing', 'locked_until' => now()->addMinute(),
        ]);

        $this->queued('/_test/queue/json', $key)->assertStatus(409)->assertHeader('Retry-After', '10');
        $this->assertSame(0, self::$calls);

        EvidenceUploadReceipt::where('idempotency_key', $key)->update(['locked_until' => now()->subMinute()]);
        $this->queued('/_test/queue/json', $key)->assertOk();
        $this->assertSame(1, self::$calls);
    }

    public function test_invalid_key_is_rejected(): void
    {
        $this->queued('/_test/queue/json', 'bukan-uuid')->assertStatus(400);
        $this->assertSame(0, self::$calls);
    }

    public function test_session_endpoint_returns_owner_and_fresh_token(): void
    {
        $response = $this->actingAs($this->user())
            ->getJson('/pwa/session')
            ->assertOk()
            ->assertJsonStructure(['user_id', 'name', 'csrf_token'])
            ->assertJson(['user_id' => 7]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        auth()->logout();
        $this->getJson('/pwa/session')->assertUnauthorized();
    }

    public function test_field_upload_routes_check_idempotency_before_live_camera(): void
    {
        foreach ([
            'waspang.evidence.upload', 'waspang.evidence.replace', 'waspang.projects.labeling.store',
            'waspang.projects.issues.store', 'waspang.projects.issues.resume', 'waspang.material-delivery.finish',
            'waspang.kronologi.store', 'teknisi.pt2.storeStep1Eviden', 'teknisi.pt2.storeStep2Eviden',
            'teknisi.pt2.storeStep3Eviden', 'teknisi.pt2.storeStep4Eviden', 'teknisi.pt2.replaceEvidence',
        ] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $queue = array_search('evidence.queue', $middleware, true);
            $camera = array_search('live.camera', $middleware, true);
            $this->assertNotFalse($queue, "{$name} belum memakai evidence.queue.");
            $this->assertLessThan($camera, $queue, "{$name}: evidence.queue harus sebelum live.camera.");
        }
    }
}
