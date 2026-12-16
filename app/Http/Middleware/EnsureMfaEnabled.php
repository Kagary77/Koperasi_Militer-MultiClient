<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE KEWAJIBAN MFA / 2FA TOTP (`mfa`)
 * ============================================================================
 * Fungsi:
 *   Mewajibkan peran berkekuasaan tinggi (`super_admin` dan `admin_koperasi`)
 *   mengaktifkan Two-Factor Authentication (TOTP) sebelum mengakses portal
 *   apabila `config('koperasi.enforce_mfa')` bernilai `true` (aktif default
 *   pada environment `production`, atau via `KOPERASI_ENFORCE_MFA=true` di `.env`).
 *
 * Korelasi:
 *   - Didaftarkan sebagai alias `mfa` di `bootstrap/app.php`.
 *   - Dipasang oleh `PortalRoutes::pusat()` dan `PortalRoutes::koperasi()`.
 *   - Mengarahkan pengguna yang belum mengaktifkan 2FA ke halaman keamanan
 *     starter kit (`two-factor.show` atau `security.edit`).
 * ============================================================================
 */
final class EnsureMfaEnabled
{
    /** @var list<string> */
    private const MFA_SETUP_ROUTES = [
        'two-factor.show',
        'security.edit',
    ];

    /**
     * Menemukan nama rute pengaturan MFA yang tersedia pada aplikasi.
     */
    public static function setupRouteName(): ?string
    {
        foreach (self::MFA_SETUP_ROUTES as $name) {
            if (Route::has($name)) {
                return $name;
            }
        }

        return null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('koperasi.enforce_mfa', false)) {
            return $next($request);
        }

        $user = $request->user('web');

        // Peran Kasir tidak diwajibkan MFA demi kecepatan operasional loket; khusus Admin & Super Admin
        if (
            $user instanceof User
            && in_array($user->role, ['super_admin', 'admin_koperasi'], true)
            && $user->two_factor_confirmed_at === null
        ) {
            $setupRoute = self::setupRouteName();

            if ($setupRoute !== null) {
                return redirect()
                    ->route($setupRoute)
                    ->with('status', 'Autentikasi dua faktor (MFA) wajib diaktifkan untuk peran Anda.');
            }

            abort(403, 'Autentikasi dua faktor (MFA) wajib diaktifkan untuk peran Anda.');
        }

        return $next($request);
    }
}
