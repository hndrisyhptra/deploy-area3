<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pengirim Firebase Cloud Messaging HTTP v1.
 *
 * Autentikasi memakai service account (JWT RS256 → OAuth2 access token,
 * di-cache sampai mendekati kedaluwarsa). Pesan dikirim sebagai data-only
 * agar service worker IMPACT (public/sw.js) yang menampilkan notifikasi.
 */
class FcmClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function configured(): bool
    {
        return (bool) config('push.firebase.project_id') && $this->credentials() !== null;
    }

    /**
     * @param  array<string, scalar|null>  $data
     *                                            Hasil status: sent | invalid_token | retry | failed.
     * @return array{status: string, http_status: int|null, message_id: string|null, error: string|null}
     */
    public function send(string $token, array $data, ?string $link = null): array
    {
        $credentials = $this->credentials();
        $projectId = config('push.firebase.project_id');
        if ($credentials === null || ! $projectId) {
            return ['status' => 'failed', 'http_status' => null, 'message_id' => null, 'error' => 'Firebase belum dikonfigurasi.'];
        }

        $message = [
            'token' => $token,
            'data' => array_map(static fn ($value) => (string) ($value ?? ''), $data),
            'webpush' => [
                'headers' => ['Urgency' => 'high', 'TTL' => (string) config('push.ttl_seconds', 86400)],
            ],
        ];
        if ($link) {
            $message['webpush']['fcm_options'] = ['link' => $link];
        }

        try {
            $accessToken = $this->accessToken($credentials);
        } catch (\Throwable $exception) {
            // Gagal ambil token OAuth: bisa jaringan, bisa kredensial salah — coba ulang, catat pesannya.
            return ['status' => 'retry', 'http_status' => null, 'message_id' => null, 'error' => 'OAuth: '.mb_substr($exception->getMessage(), 0, 250)];
        }

        try {
            $response = Http::timeout(15)
                ->withToken($accessToken)
                ->acceptJson()
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", ['message' => $message]);
        } catch (\Throwable $exception) {
            return ['status' => 'retry', 'http_status' => null, 'message_id' => null, 'error' => 'Jaringan: '.mb_substr($exception->getMessage(), 0, 200)];
        }

        if ($response->successful()) {
            return ['status' => 'sent', 'http_status' => $response->status(), 'message_id' => $response->json('name'), 'error' => null];
        }

        $status = $response->status();
        $errorStatus = (string) $response->json('error.status');
        $errorCode = collect($response->json('error.details') ?? [])->pluck('errorCode')->filter()->first();
        $error = trim(($errorCode ?: $errorStatus).': '.mb_substr((string) $response->json('error.message'), 0, 300), ': ');

        if ($status === 401) {
            Cache::forget($this->tokenCacheKey($credentials));
        }

        if ($status === 404 || in_array($errorCode, ['UNREGISTERED', 'SENDER_ID_MISMATCH'], true)
            || ($status === 400 && in_array($errorCode, ['INVALID_ARGUMENT'], true) && str_contains(strtolower($error), 'token'))) {
            return ['status' => 'invalid_token', 'http_status' => $status, 'message_id' => null, 'error' => $error];
        }

        if ($status === 429 || $status >= 500 || $status === 401) {
            return ['status' => 'retry', 'http_status' => $status, 'message_id' => null, 'error' => $error];
        }

        return ['status' => 'failed', 'http_status' => $status, 'message_id' => null, 'error' => $error ?: 'HTTP '.$status];
    }

    /** @return array{client_email: string, private_key: string, token_uri: string}|null */
    public function credentials(): ?array
    {
        $json = null;
        $path = config('push.firebase.credentials_path');
        $base64 = config('push.firebase.credentials_base64');
        if ($path && is_readable($path)) {
            $json = file_get_contents($path);
        } elseif ($base64) {
            $json = base64_decode($base64, true) ?: null;
        }

        $data = $json ? json_decode($json, true) : null;
        if (! is_array($data) || empty($data['client_email']) || empty($data['private_key'])) {
            return null;
        }

        return [
            'client_email' => $data['client_email'],
            'private_key' => $data['private_key'],
            'token_uri' => $data['token_uri'] ?? 'https://oauth2.googleapis.com/token',
        ];
    }

    private function tokenCacheKey(array $credentials): string
    {
        return 'push:fcm-token:'.sha1($credentials['client_email']);
    }

    private function accessToken(array $credentials): string
    {
        $cached = Cache::get($this->tokenCacheKey($credentials));
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $segments = [
            $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $credentials['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        $signature = '';
        if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Private key service account Firebase tidak valid.');
        }
        $segments[] = $this->base64Url($signature);

        $response = Http::asForm()->timeout(15)->post($credentials['token_uri'], [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => implode('.', $segments),
        ]);
        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException('Gagal mengambil token OAuth Firebase: HTTP '.$response->status().' '.mb_substr((string) $response->json('error_description'), 0, 200));
        }

        $token = (string) $response->json('access_token');
        Cache::put($this->tokenCacheKey($credentials), $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
