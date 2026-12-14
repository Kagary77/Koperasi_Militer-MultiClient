<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE TAMU PELANGGAN (`customer.guest`)
 * ============================================================================
 * Fungsi:
 *   Mencegah pelanggan yang sudah masuk membuka kembali halaman login,
 *   registrasi, atau lupa kata sandi, dan langsung mengarahkannya ke
 *   beranda Portal Pelanggan (`customer.landing`).
 *
 * Korelasi:
 *   - Didaftarkan sebagai alias `customer.guest` di bootstrap/app.php.
 *   - Dipasang pada grup rute tamu di routes/customer.php.
 * ============================================================================
 */
final class RedirectIfCustomerAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('customer.landing');
        }

        return $next($request);
    }
}
