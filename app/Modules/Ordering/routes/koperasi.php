<?php

/**
 * ============================================================================
 * RUTE PESANAN ONLINE, KARYAWAN, & PENGADUAN — PORTAL KOPERASI (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan 3 rute operasional manajemen transaksi & layanan purnajual:
 *   1. `GET /orders`      (`koperasi.orders.index`)     -> Antrean Pesanan Online (Admin & Kasir).
 *   2. `GET /employees`   (`koperasi.employees.index`)  -> Manajemen Staf Koperasi (khusus Admin).
 *   3. `GET /complaints`  (`koperasi.complaints.index`) -> Tiket Pengaduan Pelanggan (khusus Admin).
 *
 * Korelasi:
 *   - Dimuat langsung oleh `OrderingServiceProvider` (via `loadRoutesFrom`).
 *   - Dibungkus `PortalRoutes::koperasi()` (middleware `web`, `auth:web`, `mfa`, `koperasi`).
 *   - Rute `employees` dan `complaints` dilindungi tambahan `role:admin_koperasi`.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::koperasi(function (): void {
    // 1. Pemenuhan Pesanan Online (Admin Koperasi & Kasir; pembatalan tetap khusus Admin)
    Route::get('/orders', fn (Koperasi $koperasi) => view('ordering::koperasi.orders', ['koperasi' => $koperasi]))
        ->name('orders.index');

    // 2. Modul Manajemen Staf & Pengaduan Pelanggan (khusus Admin Koperasi)
    Route::middleware('role:admin_koperasi')->group(function (): void {
        Route::get('/employees', fn (Koperasi $koperasi) => view('ordering::koperasi.employees', ['koperasi' => $koperasi]))
            ->name('employees.index');

        Route::get('/complaints', fn (Koperasi $koperasi) => view('ordering::koperasi.complaints', ['koperasi' => $koperasi]))
            ->name('complaints.index');
    });
});
