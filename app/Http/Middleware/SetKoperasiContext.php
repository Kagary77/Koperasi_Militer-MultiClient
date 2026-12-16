<?php

namespace App\Http\Middleware;

use App\Models\Koperasi;
use App\Models\User;
use App\Support\Tenancy\KoperasiContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 * MIDDLEWARE ISOLASI TENANT PORTAL KOPERASI (`koperasi`)
 * ============================================================================
 * Fungsi:
 *   Penjaga gerbang keamanan utama pada seluruh rute `/koperasi/{koperasi:slug}/...`.
 *   Memastikan hanya staf internal aktif milik unit koperasi tersebut yang
 *   diizinkan masuk, sekaligus mengaktifkan `KoperasiContext` selama request berlangsung.
 *
 * Alur Validasi Berurutan:
 *   1. Resolusi `{koperasi}` dari route model binding atau slug -> 404 jika tidak ada.
 *   2. Status unit koperasi wajib `active` -> 403 jika ditangguhkan oleh Pusat.
 *   3. Pengguna pada guard `web` wajib login & berstatus `is_active = true`.
 *      Jika akun baru dinonaktifkan Admin (UC-22), sesi langsung diakhiri & dialihkan ke login.
 *   4. Peran wajib `admin_koperasi` atau `kasir`, dan `users.koperasi_id` wajib
 *      sama persis dengan `koperasis.id` -> 403 bila lintas koperasi atau Super Admin.
 *   5. Set `KoperasiContext`, jalankan request, lalu bersihkan pada blok `finally`.
 *
 * Korelasi:
 *   - Didaftarkan sebagai alias `koperasi` di `bootstrap/app.php`.
 *   - Dipasang otomatis oleh `App\Support\Routing\PortalRoutes::koperasi()`.
 *   - Bekerja sama dengan `BelongsToKoperasi` & `EmployeeService::setActive()`.
 * ============================================================================
 */
final class SetKoperasiContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $koperasi = $request->route('koperasi');

        if (! $koperasi instanceof Koperasi) {
            $koperasi = Koperasi::query()->where('slug', (string) $koperasi)->first();
        }

        if (! $koperasi instanceof Koperasi) {
            abort(404);
        }

        // Unit koperasi yang ditangguhkan oleh Super Admin Pusat otomatis diblokir
        if (! $koperasi->isActive()) {
            abort(403);
        }

        $user = $request->user('web');

        if (! $user instanceof User) {
            abort(403);
        }

        // UC-22: Jika akun karyawan dinonaktifkan saat masih memiliki sesi, paksa logout segera
        if (! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Akun Anda telah dinonaktifkan oleh Admin Koperasi.']);
        }

        // Penegakan isolasi tenant ketat: staf hanya boleh mengakses koperasi miliknya sendiri
        if (
            ! in_array($user->role, ['admin_koperasi', 'kasir'], true)
            || (int) $user->koperasi_id !== (int) $koperasi->id
        ) {
            abort(403);
        }

        $context = app(KoperasiContext::class);
        $context->set($koperasi);

        try {
            return $next($request);
        } finally {
            // Wajib dibersihkan agar konteks tenant tidak terbawa ke request/test berikutnya
            $context->clear();
        }
    }
}
