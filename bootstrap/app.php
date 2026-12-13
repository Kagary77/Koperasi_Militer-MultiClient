<?php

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
    // 👇 INI DIA BAGIAN YANG DICARI 👇
           ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth.anggota'  => \App\Modules\Ordering\Http\Middleware\EnsureAnggotaAuthenticated::class,
            'guest.anggota' => \App\Modules\Ordering\Http\Middleware\RedirectIfAnggotaAuthenticated::class,
            'mfa'           => \App\Http\Middleware\EnsureMfaEnabled::class,
            'role'          => \App\Http\Middleware\EnsureUserHasRole::class,
            'koperasi'      => \App\Http\Middleware\SetKoperasiContext::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/qris',
        ]);
    

        $middleware->validateCsrfTokens(except: [
            'webhooks/qris',
        ]);
    })

       
    

    // 👆 SAMPAI SINI 👆
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();