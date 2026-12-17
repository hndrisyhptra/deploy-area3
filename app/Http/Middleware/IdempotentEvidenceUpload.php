<?php

namespace App\Http\Middleware;

use App\Models\EvidenceUploadReceipt;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Unggahan eviden dari antrean HP (resources/js/evidence-queue.js) membawa
 * header X-Idempotency-Key. Middleware ini:
 *
 * 1. Menjalankan controller sekali per (user, key). Pengiriman ulang dengan
 *    key yang sama mendapat hasil tersimpan, sehingga eviden tidak ganda
 *    walau respons pertama hilang atau app crash saat mengunggah.
 * 2. Menyeragamkan hasil menjadi JSON. Redirect dengan flash `error` atau
 *    error validasi menjadi 422; redirect sukses menjadi 200 berisi pesan
 *    dan alamat tujuan, agar antrean tahu hasil sebenarnya.
 *
 * Permintaan tanpa header berjalan seperti biasa.
 */
final class IdempotentEvidenceUpload
{
    public const HEADER = 'X-Idempotency-Key';

    private const LEASE_SECONDS = 120;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->headers->get(self::HEADER);
        if ($key === null || $key === '') {
            return $next($request);
        }
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key)) {
            return response()->json(['message' => 'Kunci unggahan tidak valid.'], 400);
        }

        $userId = $request->user()?->getKey();
        if ($userId === null) {
            return response()->json(['message' => 'Sesi login berakhir. Silakan login kembali.'], 401);
        }

        [$receipt, $replay] = $this->claim((int) $userId, strtolower($key), $request);
        if ($replay instanceof JsonResponse) {
            return $replay;
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $receipt->delete();
            throw $exception;
        }

        [$status, $body] = $this->normalize($request, $response);

        if ($status >= 500) {
            // Gagal sementara: lepaskan kunci agar HP boleh mencoba lagi.
            $receipt->delete();

            return response()->json($body, $status);
        }

        $receipt->forceFill([
            'status' => EvidenceUploadReceipt::COMPLETED,
            'response_status' => $status,
            'response_body' => $body,
            'locked_until' => null,
        ])->save();

        return response()->json($body, $status);
    }

    /**
     * @return array{0: EvidenceUploadReceipt|null, 1: JsonResponse|null}
     */
    private function claim(int $userId, string $key, Request $request): array
    {
        try {
            return [EvidenceUploadReceipt::create([
                'user_id' => $userId,
                'idempotency_key' => $key,
                'route_name' => $request->route()?->getName(),
                'status' => EvidenceUploadReceipt::PROCESSING,
                'locked_until' => now()->addSeconds(self::LEASE_SECONDS),
            ]), null];
        } catch (UniqueConstraintViolationException) {
            // Sudah pernah diterima; lanjut ke pemeriksaan di bawah.
        }

        $receipt = EvidenceUploadReceipt::where('user_id', $userId)->where('idempotency_key', $key)->first();
        if ($receipt === null) {
            return [null, response()->json(['message' => 'Unggahan sedang diproses. Coba lagi sebentar.'], 409)->header('Retry-After', '10')];
        }

        if ($receipt->status === EvidenceUploadReceipt::COMPLETED) {
            return [$receipt, response()
                ->json($receipt->response_body ?? ['message' => 'Eviden sudah diterima.'], $receipt->response_status ?? 200)
                ->header('X-Idempotent-Replay', '1')];
        }

        if ($receipt->locked_until !== null && $receipt->locked_until->isFuture()) {
            return [$receipt, response()->json(['message' => 'Unggahan sebelumnya masih diproses. Coba lagi sebentar.'], 409)->header('Retry-After', '10')];
        }

        // Proses sebelumnya terhenti (mis. worker mati) tanpa hasil: ambil alih.
        $taken = EvidenceUploadReceipt::whereKey($receipt->getKey())
            ->where('status', EvidenceUploadReceipt::PROCESSING)
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', now()))
            ->update(['locked_until' => now()->addSeconds(self::LEASE_SECONDS), 'updated_at' => now()]);

        if ($taken === 0) {
            return [$receipt, response()->json(['message' => 'Unggahan sebelumnya masih diproses. Coba lagi sebentar.'], 409)->header('Retry-After', '10')];
        }

        return [$receipt->refresh(), null];
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function normalize(Request $request, Response $response): array
    {
        $status = $response->getStatusCode();

        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);

            return [$status, is_array($data) ? $data : ['message' => (string) $data]];
        }

        if ($response instanceof RedirectResponse) {
            $session = $request->hasSession() ? $request->session() : null;
            $errors = $session?->get('errors');
            $errorMessage = $session?->get('error');
            if ($errorMessage === null && $errors instanceof ViewErrorBag && $errors->any()) {
                $errorMessage = $errors->first();
            }

            if ($errorMessage !== null) {
                $session?->forget(['error', 'errors']);

                return [422, array_filter([
                    'message' => (string) $errorMessage,
                    'errors' => $errors instanceof ViewErrorBag ? $errors->getBag('default')->toArray() : null,
                ])];
            }

            return [200, [
                'message' => (string) ($session?->get('success') ?? $session?->get('warning') ?? 'Eviden berhasil dikirim.'),
                'redirect' => $response->getTargetUrl(),
            ]];
        }

        if ($status >= 200 && $status < 400) {
            return [200, ['message' => 'Eviden berhasil dikirim.']];
        }

        return [$status, ['message' => $status === 419
            ? 'Sesi halaman berakhir. Muat ulang halaman.'
            : 'Server menolak unggahan (HTTP '.$status.').']];
    }
}
