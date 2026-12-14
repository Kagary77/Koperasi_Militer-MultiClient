<?php

/**
 * ============================================================================
 * RUTE PORTAL ADMIN PUSAT (routes/pusat.php)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan seluruh halaman Portal Pusat di bawah prefix URL `/pusat`
 *   dan prefix nama rute `pusat.*`.
 *
 * Korelasi:
 *   - Dimuat melalui App\Support\Routing\PortalRoutes::pusat() di bootstrap/app.php
 *     yang otomatis memasang middleware `auth:web`, `role:super_admin`, dan `mfa`.
 *   - View `reporting::pusat.dashboard` berasal dari modul Reporting.
 *   - View `pusat::pusat.*` berasal dari modul Pusat (PusatServiceProvider).
 *   - Seluruh tautan menu merujuk ke nama rute di berkas ini pada
 *     resources/views/components/layouts/pusat.blade.php.
 * ============================================================================
 */

use Illuminate\Support\Facades\Route;

// 1. Dashboard Eksekutif Nasional (Modul Reporting)
Route::get('/', fn () => view('reporting::pusat.dashboard'))
    ->name('dashboard');

// 2. Manajemen Unit Koperasi & Onboarding Admin Koperasi Perdana (Modul Pusat)
Route::get('/koperasi', fn () => view('pusat::pusat.koperasi'))
    ->name('koperasi.index');

// 3. Tata Kelola Nasional: Tarif/PPN & Master Kategori Global (Modul Pusat)
Route::get('/tata-kelola', fn () => view('pusat::pusat.governance'))
    ->name('governance.index');

// 4. Jejak Audit Lintas Tenant — Read-Only (Modul Pusat)
Route::get('/audit-logs', fn () => view('pusat::pusat.audit-logs'))
    ->name('audit-logs.index');

// 5. Laporan Konsolidasi Nasional & Ekspor CSV (Modul Pusat)
Route::get('/laporan', fn () => view('pusat::pusat.reports'))
    ->name('reports.index');
