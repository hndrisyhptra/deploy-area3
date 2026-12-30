<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnforceWebSessionAge
{
    public const SESSION_KEY = 'impact.signed_in_at';

    private const MAX_AGE_SECONDS = 8 * 60 * 60;

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        if ($guard->user() === null) {
            return $next($request);
        }

        $session = $request->session();
        $signedInAt = $session->get(self::SESSION_KEY);

        // The web guard can have an authenticated principal without a persisted
        // browser session. The age limit applies to browser sessions and recall cookies.
        if ($signedInAt === null && ! $session->has($guard->getName()) && ! $guard->viaRemember()) {
            return $next($request);
        }

        $now = now()->timestamp;
        if (is_int($signedInAt) && $signedInAt > 0 && $signedInAt <= $now
            && $now - $signedInAt < self::MAX_AGE_SECONDS && ! $guard->viaRemember()) {
            return $next($request);
        }

        $guard->logout();
        $session->invalidate();
        $session->regenerateToken();

        $message = 'Sesi login telah berakhir. Silakan login kembali.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 401)
            : redirect()->guest(route('login'))->with('status', $message);
    }
}
