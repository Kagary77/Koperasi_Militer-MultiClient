<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE VERIFIKASI SUREL PELANGGAN (`customer.verified`)
 * ============================================================================
 * Fungsi:
 *   Memastikan pelanggan yang sudah login telah memverifikasi alamat surelnya
 *   (`customers.email_verified_at !== null`) sebelum melakukan transaksi kritis
 *   seperti keranjang belanja, checkout, pembayaran QRIS, atau pengaduan.
 *
 * Korelasi:
 *   - Didaftarkan sebagai alias `customer.verified` di bootstrap/app.php.
 *   - Mengarahkan pelanggan yang belum terverifikasi ke `customer.verification.notice`.
 *   - Tautan verifikasi dikirim via `App\Notifications\VerifyCustomerEmailNotification`.
 * ============================================================================
 */
final class EnsureCustomerEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            return redirect()->guest(route('customer.login'));
        }

        if (! $customer->hasVerifiedEmail()) {
            return redirect()
                ->route('customer.verification.notice')
                ->with('warning', 'Silakan verifikasi alamat surel Anda terlebih dahulu untuk melanjutkan transaksi.');
        }

        return $next($request);
    }
}
