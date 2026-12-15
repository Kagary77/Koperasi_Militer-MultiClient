<?php

/**
 * ============================================================================
 * RUTE LAPORAN PENJUALAN & EKSPOR — PORTAL KOPERASI (Modul Reporting — UC-16)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan 3 rute pelaporan keuangan khusus Admin Koperasi:
 *   1. `GET /reports`            (`koperasi.reports.index`)      -> Laporan Penjualan Interaktif.
 *   2. `GET /reports/export/csv` (`koperasi.reports.export.csv`) -> Unduh CSV (UTF-8 BOM Excel).
 *   3. `GET /reports/export/pdf` (`koperasi.reports.export.pdf`) -> Halaman Cetak / Simpan PDF.
 *
 * Korelasi:
 *   - Dimuat langsung oleh `ReportingServiceProvider` (via `loadRoutesFrom`).
 *   - Dibungkus `PortalRoutes::koperasi()` + middleware `role:admin_koperasi`
 *     sehingga peran Kasir otomatis ditolak (HTTP 403).
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Modules\Reporting\Http\Controllers\KoperasiReportExportController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::koperasi(function (): void {
    Route::middleware('role:admin_koperasi')->group(function (): void {
        Route::get('/reports', fn (Koperasi $koperasi) => view('reporting::koperasi.reports', ['koperasi' => $koperasi]))
            ->name('reports.index');

        Route::get('/reports/export/csv', [KoperasiReportExportController::class, 'csv'])
            ->name('reports.export.csv');

        Route::get('/reports/export/pdf', [KoperasiReportExportController::class, 'printPdf'])
            ->name('reports.export.pdf');
    });
});
