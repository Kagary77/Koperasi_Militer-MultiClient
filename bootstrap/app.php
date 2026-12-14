<?php

/**
 * ============================================================================
 * KONFIGURASI BOOTSTRAP APLIKASI (bootstrap/app.php)
 * ============================================================================
 * Fungsi:
 *   Mengonfigurasi routing multi-portal (Pelanggan, Koperasi, Pusat), alias
 *   middleware keamanan (role, koperasi, mfa), serta pengecualian CSRF khusus
 *   endpoint webhook server-to-server dari Xendit.
 *
 * Korelasi:
 *   - Rute portal dimuat via App\Support\Routing\PortalRoutes.
 *   - Endpoint `webhooks/xendit` didaftarkan pada app/Modules/Payments/routes/web.php
 *     dan diamankan dengan verifikasi header `x-callback-token` di XenditWebhookController.
 * ============================================================================
 */

use App\Http\Middleware\EnsureMfaEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SetKoperasiContext;
use App\Support\Routing\PortalRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            PortalRoutes::customer(base_path('routes/customer.php'));
            PortalRoutes::koperasi(base_path('routes/koperasi.php'));
            PortalRoutes::pusat(base_path('routes/pusat.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Alias middleware otorisasi peran, konteks tenant koperasi, dan kewajiban MFA
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'koperasi' => SetKoperasiContext::class,
            'mfa' => EnsureMfaEnabled::class,
        ]);

        // Webhook Xendit adalah permintaan server-to-server tanpa sesi browser (diverifikasi x-callback-token)
        $middleware->validateCsrfTokens(except: [
            'webhooks/xendit',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
