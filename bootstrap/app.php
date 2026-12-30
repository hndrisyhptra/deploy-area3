<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
    $middleware->web(append: [
        \App\Http\Middleware\PreventBackHistory::class,
        \App\Http\Middleware\EnforceWebSessionAge::class,
        \App\Http\Middleware\TrackLastActivity::class,
        \App\Http\Middleware\EnforceOfficeIdleTimeout::class,
    ]);

    // Dipakai oleh routes/api.php untuk mengamankan endpoint webhook
    // (lihat App\Http\Middleware\VerifyWebhookApiToken).
    //
    // 'role' (2026-09-08): middleware role-based backend, dipakai di
    // routes/web.php sebagai ->middleware('role:admin,superadmin,...').
    // Lihat App\Http\Middleware\CheckRole untuk detailnya.
    $middleware->alias([
        'verify.webhook.token' => \App\Http\Middleware\VerifyWebhookApiToken::class,
        'role' => \App\Http\Middleware\CheckRole::class,
        // Foto eviden lapangan wajib dari Kamera Live IMPACT (config/evidence.php).
        'live.camera' => \App\Http\Middleware\EnsureLiveCameraEvidence::class,
        // Unggahan antrean HP: kirim ulang dengan X-Idempotency-Key tidak membuat eviden ganda.
        'evidence.queue' => \App\Http\Middleware\IdempotentEvidenceUpload::class,
    ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
