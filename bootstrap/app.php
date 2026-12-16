<?php

/**
 * ============================================================================
 * KONFIGURASI BOOTSTRAP APLIKASI (bootstrap/app.php)
 * ============================================================================
 * Fungsi:
 *   Mengonfigurasi routing multi-portal (Pelanggan, Koperasi, Pusat), alias
 *   middleware keamanan internal & pelanggan, kepercayaan reverse proxy HTTPS
 *   (Railway/Cloudflare), serta pengecualian CSRF khusus webhook Xendit.
 *
 * Korelasi:
 *   - Rute portal dimuat via `App\Support\Routing\PortalRoutes`.
 *   - Middleware internal  : `role`, `koperasi`, `mfa` (guard `web`).
 *   - Middleware pelanggan : `customer.auth`, `customer.verified`, `customer.guest` (guard `customer`).
 *   - Endpoint `webhooks/xendit` diamankan dengan header `x-callback-token` di `XenditWebhookController`.
 * ============================================================================
 */

use App\Http\Middleware\EnsureCustomerAuthenticated;
use App\Http\Middleware\EnsureCustomerEmailVerified;
use App\Http\Middleware\EnsureMfaEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RedirectIfCustomerAuthenticated;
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
        // Percayai header reverse proxy HTTPS (Railway / Cloudflare) agar Signed URL
        // verifikasi surel, reset sandi, dan Livewire file upload tetap valid di produksi.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            // Middleware Portal Internal (Super Admin Pusat, Admin Koperasi, Kasir)
            'role' => EnsureUserHasRole::class,
            'koperasi' => SetKoperasiContext::class,
            'mfa' => EnsureMfaEnabled::class,

            // Middleware Portal Pelanggan / Anggota (guard: customer)
            'customer.auth' => EnsureCustomerAuthenticated::class,
            'customer.verified' => EnsureCustomerEmailVerified::class,
            'customer.guest' => RedirectIfCustomerAuthenticated::class,
        ]);

        // Webhook Xendit adalah permintaan server-to-server tanpa sesi browser (diverifikasi x-callback-token)
        $middleware->validateCsrfTokens(except: [
            'webhooks/xendit',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
