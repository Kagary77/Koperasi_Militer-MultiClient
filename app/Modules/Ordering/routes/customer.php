<?php

/**
 * ============================================================================
 * RUTE KERANJANG, CHECKOUT, PESANAN, & PENGADUAN PELANGGAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan seluruh rute transaksi & layanan purnajual pelanggan yang
 *   terproteksi penuh oleh guard `customer` + verifikasi surel:
 *   1. `/k/{koperasi:slug}/keranjang`      -> Keranjang belanja per koperasi (Tahap P2).
 *   2. `/k/{koperasi:slug}/checkout`       -> Konfirmasi & pembuatan pesanan (Tahap P3).
 *   3. `/pelanggan/pesanan`                -> Riwayat seluruh pesanan pelanggan (Tahap P3).
 *   4. `/pelanggan/pesanan/{orderNumber}`  -> Detail pesanan & pembayaran QRIS Xendit (Tahap P3).
 *   5. `/pelanggan/pengaduan`              -> Pengajuan & pelacakan pengaduan (Tahap P4).
 *
 * Korelasi:
 *   - Dimuat otomatis oleh `OrderingServiceProvider` melalui `PortalRoutes::customer()`
 *     dengan prefix nama rute otomatis `customer.`.
 *   - Seluruh rute ini terhubung langsung ke navigasi `components/layouts/customer.blade.php`.
 * ============================================================================
 */

use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware(['customer.auth', 'customer.verified'])->group(function (): void {
    // 1. Halaman Keranjang Belanja Pelanggan per Unit Koperasi (UC-05)
    Route::get('/k/{koperasi:slug}/keranjang', function (Koperasi $koperasi) {
        abort_unless($koperasi->isActive(), 404, 'Unit koperasi tidak ditemukan atau sedang tidak aktif.');

        return view('ordering::customer.cart', [
            'koperasi' => $koperasi,
        ]);
    })->name('cart.show');

    // 2. Halaman Konfirmasi Checkout per Unit Koperasi (UC-06 & UC-07)
    Route::get('/k/{koperasi:slug}/checkout', function (Koperasi $koperasi) {
        abort_unless($koperasi->isActive(), 404, 'Unit koperasi tidak ditemukan atau sedang tidak aktif.');

        return view('ordering::customer.checkout', [
            'koperasi' => $koperasi,
        ]);
    })->name('checkout.show');

    // 3. Halaman Daftar Riwayat Pesanan Pelanggan (UC-10)
    Route::get('/pelanggan/pesanan', function () {
        return view('ordering::customer.orders');
    })->name('orders.index');

    // 4. Halaman Detail Pesanan, Pelacakan Status, & Pembayaran QRIS Xendit (UC-08 & UC-10)
    Route::get('/pelanggan/pesanan/{orderNumber}', function (string $orderNumber) {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        // Isolasi kepemilikan ketat: pelanggan hanya boleh melihat pesanannya sendiri
        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->with('koperasi:id,name,slug')
            ->where('customer_id', $customer->id)
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        return view('ordering::customer.order-detail', [
            'order' => $order,
        ]);
    })->name('orders.show');

    // 5. Halaman Pengaduan & Layanan Pelanggan (UC-11)
    Route::get('/pelanggan/pengaduan', function (Request $request) {
        return view('ordering::customer.complaints', [
            'initialOrderNumber' => trim((string) $request->query('order', '')),
        ]);
    })->name('complaints.index');
});
