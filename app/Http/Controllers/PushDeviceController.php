<?php

namespace App\Http\Controllers;

use App\Models\PushDevice;
use App\Models\PushMessage;
use App\Services\Push\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Registrasi token FCM perangkat, uji kirim, dan penanda notifikasi dibuka. */
final class PushDeviceController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|string|min:20|max:4096',
            'platform' => 'nullable|string|max:20',
            'standalone' => 'nullable|boolean',
        ]);

        $hash = PushDevice::hashToken($data['token']);
        $device = PushDevice::firstOrNew(['token_hash' => $hash]);
        $device->forceFill([
            // Token yang pindah akun (logout/login di HP yang sama) ikut pindah pemilik.
            'user_id' => $request->user()->getKey(),
            'token' => $data['token'],
            'platform' => $data['platform'] ?? null,
            'standalone' => (bool) ($data['standalone'] ?? false),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'last_seen_at' => now(),
            'revoked_at' => null,
            'revoked_reason' => null,
        ])->save();

        return response()->json([
            'message' => 'Notifikasi aktif di perangkat ini.',
            'device_id' => $device->getKey(),
            'devices' => PushDevice::active()->where('user_id', $request->user()->getKey())->count(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => 'required|string|max:4096']);

        PushDevice::where('token_hash', PushDevice::hashToken($data['token']))
            ->where('user_id', $request->user()->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => 'logout / dimatikan pengguna', 'updated_at' => now()]);

        return response()->json(['message' => 'Notifikasi dimatikan di perangkat ini.']);
    }

    public function test(Request $request, PushNotifier $notifier): JsonResponse|RedirectResponse
    {
        $message = $notifier->notify([$request->user()], [
            'category' => PushMessage::CATEGORY_TEST,
            'event_type' => 'test',
            'title' => 'Tes notifikasi IMPACT',
            'body' => 'Jika pesan ini muncul, push notification di perangkat Anda sudah aktif.',
            'url' => url('/dashboard'),
        ])->first();

        $text = ! config('push.enabled')
            ? 'Push belum diaktifkan di server (PUSH_ENABLED=false). Pesan uji hanya dicatat di log.'
            : 'Pesan uji dikirim. Notifikasi akan muncul dalam beberapa detik.';

        return $request->expectsJson()
            ? response()->json(['message' => $text, 'id' => $message?->getKey(), 'status' => $message?->status])
            : back()->with('success', $text);
    }

    /** Dibuka dari notifikasi: catat waktu dibuka lalu arahkan ke tujuan. */
    public function open(Request $request, PushMessage $message): RedirectResponse
    {
        abort_unless((int) $message->user_id === (int) $request->user()->getKey(), 404);

        if ($message->opened_at === null) {
            $message->forceFill(['opened_at' => now()])->save();
        }

        $target = (string) ($message->url ?: url('/dashboard'));
        $sameHost = parse_url($target, PHP_URL_HOST) === null || parse_url($target, PHP_URL_HOST) === $request->getHost();

        return redirect()->to($sameHost ? $target : url('/dashboard'));
    }
}
