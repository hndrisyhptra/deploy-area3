<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dipakai antrean eviden HP sebelum mengirim ulang unggahan tertunda:
 * memastikan sesi masih aktif, akun pemilik antrean sama, dan memberi
 * token CSRF terbaru (token di halaman tersimpan bisa sudah kedaluwarsa).
 */
final class PwaSessionController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user_id' => $user->getKey(),
            'name' => $user->name,
            'csrf_token' => csrf_token(),
        ])->header('Cache-Control', 'no-store');
    }
}
