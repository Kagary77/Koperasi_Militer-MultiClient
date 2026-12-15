<?php

/**
 * ============================================================================
 * RUTE INTI PORTAL KOPERASI (routes/koperasi.php)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan rute beranda Dashboard Portal Koperasi (`/koperasi/{koperasi:slug}/dashboard`).
 *
 * Korelasi:
 *   - Dimuat melalui `App\Support\Routing\PortalRoutes::koperasi()` di `bootstrap/app.php`,
 *     yang otomatis memasang middleware `web`, `auth:web`, `mfa`, `koperasi`, prefix URL
 *     `/koperasi/{koperasi:slug}`, dan prefix nama rute `koperasi.`.
 *   - Rute fitur operasional koperasi lainnya berada secara modular pada:
 *       * `app/Modules/Catalog/routes/koperasi.php`   (Produk & Stok)
 *       * `app/Modules/Pos/routes/koperasi.php`       (Terminal POS, Struk, Void)
 *       * `app/Modules/Ordering/routes/koperasi.php`  (Pesanan Online, Karyawan, Pengaduan)
 *       * `app/Modules/Reporting/routes/koperasi.php` (Laporan Penjualan, CSV/PDF)
 * ============================================================================
 */

use App\Http\Controllers\Koperasi\KoperasiDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', KoperasiDashboardController::class)->name('dashboard');
