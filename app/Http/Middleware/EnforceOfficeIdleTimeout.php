<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun kantor keluar lebih awal setelah tidak aktif selama
 * `session.office_idle_minutes` (default 120 menit). Semua akun juga
 * mengikuti batas usia login dari EnforceWebSessionAge.
 */
final class EnforceOfficeIdleTimeout
{
    public const SESSION_KEY = 'impact.office_last_seen_at';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $limit = (int) config('session.office_idle_minutes', 120);

        if ($user === null || $limit <= 0 || in_array($user->role, (array) config('session.field_roles', []), true)) {
            return $next($request);
        }

        $session = $request->session();
        $lastSeen = (int) $session->get(self::SESSION_KEY, 0);

        if ($lastSeen > 0 && now()->timestamp - $lastSeen > $limit * 60) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();

            $message = 'Sesi berakhir karena tidak ada aktivitas. Silakan login kembali.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 401)
                : redirect()->guest(route('login'))->with('status', $message);
        }

        $session->put(self::SESSION_KEY, now()->timestamp);

        return $next($request);
    }
}
