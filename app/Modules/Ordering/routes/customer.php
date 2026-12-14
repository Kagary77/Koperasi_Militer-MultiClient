<?php

/**
 * ============================================================================
 * RUTE KERANJANG & TRANSAKSI PORTAL PELANGGAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan rute terproteksi (`customer.auth` + `customer.verified`)
 *   untuk pengelolaan keranjang belanja per unit koperasi (Tahap P2), dan akan
 *   diperluas untuk checkout, pembayaran QRIS, pesanan, serta pengaduan (Tahap P3–P4).
 *
 * Korelasi:
 *   - Dimuat otomatis oleh `OrderingServiceProvider` melalui `PortalRoutes::customer()`
 *     sehingga nama rute lengkap menjadi `customer.cart.show`.
 *   - Dilindungi middleware guard pelanggan `customer.auth` dan `customer.verified`
 *     (didaftarkan di bootstrap/app.php pada Tahap P1A).
 * ============================================================================
 */

use App\Models\Koperasi;
use Illuminate\Support\Facades\Route;

Route::middleware(['customer.auth', 'customer.verified'])->group(function (): void {
    // Halaman Keranjang Belanja Pelanggan per Unit Koperasi (UC-05)
    Route::get('/k/{koperasi:slug}/keranjang', function (Koperasi $koperasi) {
        abort_unless($koperasi->isActive(), 404, 'Unit koperasi tidak ditemukan atau sedang tidak aktif.');

        return view('ordering::customer.cart', [
            'koperasi' => $koperasi,
        ]);
    })->name('cart.show');
});
