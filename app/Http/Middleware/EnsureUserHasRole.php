<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE OTORISASI PERAN INTERNAL (`role:...`)
 * ============================================================================
 * Fungsi:
 *   Membatasi akses rute internal (guard `web`) hanya kepada pengguna aktif
 *   yang memiliki salah satu peran yang diizinkan (mis. `role:admin_koperasi`
 *   untuk halaman Manajemen Karyawan, Pengaduan, Void, dan Laporan Penjualan;
 *   atau `role:super_admin` untuk seluruh rute Portal Pusat).
 *
 * Korelasi:
 *   - Didaftarkan sebagai alias `role` di `bootstrap/app.php`.
 *   - Dipakai pada `PortalRoutes::pusat()` serta file rute modul
 *     `app/Modules/{Ordering,Pos,Reporting}/routes/koperasi.php`.
 * ============================================================================
 */
final class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user('web');

        if (! $user instanceof User || ! $user->isActive() || ! in_array($user->role, $roles, true)) {
            abort(403);
        }

        return $next($request);
    }
}
