<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE AUTENTIKASI PELANGGAN (`customer.auth`)
 * ============================================================================
 * Fungsi:
 *   Memastikan pengunjung telah masuk melalui guard `customer` dan akunnya
 *   berstatus aktif (`is_active = true`). Jika belum masuk, arahkan ke halaman
 *   login khusus pelanggan (`customer.login`) — bukan ke login staf internal.
 *
 * Korelasi:
 *   - Didaftarkan sebagai alias `customer.auth` di bootstrap/app.php.
 *   - Menggunakan guard `customer` dari config/auth.php (model App\Models\Customer).
 *   - Dipasang pada seluruh rute terproteksi di routes/customer.php dan modul
 *     Ordering sisi pelanggan (keranjang, checkout, pesanan, pengaduan).
 * ============================================================================
 */
final class EnsureCustomerAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            return redirect()->guest(route('customer.login'));
        }

        // Jika akun pelanggan dinonaktifkan di tengah sesi, paksa keluar dengan aman
        if (! $customer->isActive()) {
            Auth::guard('customer')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('customer.login')
                ->withErrors(['email' => 'Akun pelanggan Anda saat ini dinonaktifkan. Silakan hubungi pengelola koperasi.']);
        }

        return $next($request);
    }
}
