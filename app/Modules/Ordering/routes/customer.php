<?php

/**
 * ============================================================================
 * RUTE KERANJANG, CHECKOUT, & PESANAN PORTAL PELANGGAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan seluruh rute transaksi pelanggan yang terproteksi penuh oleh
 *   guard `customer` dan kewajiban verifikasi surel (`customer.auth`, `customer.verified`):
 *   1. `/k/{koperasi:slug}/keranjang`      -> Keranjang belanja per koperasi (Tahap P2).
 *   2. `/k/{koperasi:slug}/checkout`       -> Konfirmasi & pembuatan pesanan (Tahap P3).
 *   3. `/pelanggan/pesanan`                -> Riwayat seluruh pesanan pelanggan (Tahap P3).
 *   4. `/pelanggan/pesanan/{orderNumber}`  -> Detail pesanan & pembayaran QRIS Xendit (Tahap P3).
 *
 * Korelasi:
 *   - Dimuat otomatis oleh `OrderingServiceProvider` melalui `PortalRoutes::customer()`
 *     dengan prefix nama rute otomatis `customer.`.
 *   - Rute `customer.orders.index` otomatis muncul pada menu navigasi "Pesanan Saya"
 *     di `resources/views/components/layouts/customer.blade.php`.
 *   - Rute `customer.checkout.show` otomatis mengaktifkan tombol checkout pada `ordering::cart-view`.
 * ============================================================================
 */

use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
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
});
