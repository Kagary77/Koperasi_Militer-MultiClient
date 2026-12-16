<?php

namespace App\Modules\Reporting;

use App\Modules\ModuleServiceProvider;

/**
 * ============================================================================
 * SERVICE PROVIDER MODUL REPORTING (app/Modules/Reporting/ReportingServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Menghubungkan modul Reporting (laporan penjualan per koperasi, ekspor CSV/PDF,
 *   scheduler snapshot harian, dan agregasi dashboard nasional Pusat) ke siklus
 *   hidup aplikasi melalui `ModuleServiceProvider`.
 *
 * Korelasi:
 *   - Didaftarkan pada `bootstrap/providers.php`.
 *   - Alias `'reporting'` otomatis mendaftarkan:
 *       1. Blade views pada `app/Modules/Reporting/resources/views` (`reporting::...`).
 *       2. Komponen Livewire 4 pada `.../resources/views/livewire`:
 *          - `reporting::sales-report`    (Laporan Penjualan Koperasi — UC-16).
 *          - `reporting::pusat-dashboard` (Dashboard Konsolidasi Nasional Pusat).
 *       3. Berkas rute `routes/koperasi.php`.
 * ============================================================================
 */
final class ReportingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Layanan pelaporan (KoperasiSalesReportService, DailyReportSnapshotService,
        // PusatDashboardService) di-resolve otomatis oleh Service Container Laravel.
    }

    protected function moduleAlias(): string
    {
        return 'reporting';
    }
}
