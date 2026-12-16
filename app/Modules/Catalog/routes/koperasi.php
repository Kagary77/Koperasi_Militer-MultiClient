<?php

/**
 * ============================================================================
 * RUTE MANAJEMEN PRODUK & STOK — PORTAL KOPERASI (Modul Catalog)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan halaman pengelolaan produk, kategori lokal, penyesuaian stok
 *   (UC-12), dan sakelar cepat habis 1-ketukan (UC-13) untuk staf koperasi.
 *
 * Korelasi:
 *   - Dimuat langsung oleh `CatalogServiceProvider` (via `loadRoutesFrom`).
 *   - Dibungkus `PortalRoutes::koperasi()` sehingga URL lengkap menjadi
 *     `/koperasi/{koperasi:slug}/products` dengan nama `koperasi.products.index`.
 *   - Dapat diakses Admin Koperasi (CRUD penuh + stok) maupun Kasir (khusus
 *     melihat daftar & menekan sakelar ketersediaan 1-ketukan UC-13).
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::koperasi(function (): void {
    Route::get('/products', fn (Koperasi $koperasi) => view('catalog::koperasi.products', ['koperasi' => $koperasi]))
        ->name('products.index');
});
