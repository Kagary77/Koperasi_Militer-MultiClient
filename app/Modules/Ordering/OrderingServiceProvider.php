<?php

namespace App\Modules\Ordering;

use App\Modules\ModuleServiceProvider;

/**
 * ============================================================================
 * SERVICE PROVIDER MODUL ORDERING (app/Modules/Ordering/OrderingServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Menghubungkan modul Ordering (keranjang belanja, checkout atomik, pemenuhan
 *   pesanan online, manajemen karyawan koperasi, serta tiket pengaduan) ke
 *   siklus hidup aplikasi melalui `ModuleServiceProvider`.
 *
 * Korelasi:
 *   - Didaftarkan pada `bootstrap/providers.php`.
 *   - Alias `'ordering'` otomatis mendaftarkan:
 *       1. Blade views pada `app/Modules/Ordering/resources/views` (`ordering::...`).
 *       2. Komponen Livewire 4 pada `.../resources/views/livewire`:
 *          - Sisi Koperasi  : `ordering::order-manager`, `ordering::employee-manager`,
 *                             `ordering::complaint-manager`.
 *          - Sisi Pelanggan : `ordering::cart-view`, `ordering::checkout-view`,
 *                             `ordering::customer-orders`, `ordering::customer-order-detail`,
 *                             `ordering::customer-complaints`.
 *       3. Berkas rute `routes/koperasi.php` dan `routes/customer.php`.
 * ============================================================================
 */
final class OrderingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Seluruh layanan Ordering (KoperasiOrderService, ComplaintService, EmployeeService,
        // CustomerCartService, CustomerCheckoutService, CustomerComplaintService)
        // di-resolve otomatis oleh Service Container Laravel.
    }

    protected function moduleAlias(): string
    {
        return 'ordering';
    }
}
