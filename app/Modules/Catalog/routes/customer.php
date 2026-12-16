<?php

/**
 * ============================================================================
 * RUTE ETALASE KATALOG PORTAL PELANGGAN (Modul Catalog — UC-03)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan rute publik untuk melihat katalog produk suatu unit koperasi
 *   aktif berdasarkan slug (`/k/{koperasi:slug}`).
 *
 * Korelasi:
 *   - Dimuat otomatis oleh `CatalogServiceProvider` melalui `PortalRoutes::customer()`
 *     sehingga nama rute lengkap menjadi `customer.catalog.show`.
 *   - Dipanggil oleh tautan kartu unit koperasi pada `resources/views/customer/landing.blade.php`.
 *   - Unit koperasi berstatus `inactive` langsung mengembalikan HTTP 404.
 * ============================================================================
 */

use App\Models\Koperasi;
use Illuminate\Support\Facades\Route;

Route::get('/k/{koperasi:slug}', function (Koperasi $koperasi) {
    abort_unless($koperasi->isActive(), 404, 'Unit koperasi tidak ditemukan atau sedang tidak aktif.');

    return view('catalog::customer.storefront', [
        'koperasi' => $koperasi,
    ]);
})->name('catalog.show');
