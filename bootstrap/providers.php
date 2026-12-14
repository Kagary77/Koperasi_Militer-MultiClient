<?php

/**
 * ============================================================================
 * REGISTRASI SERVICE PROVIDER APLIKASI (bootstrap/providers.php)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan seluruh ServiceProvider modul domain dan penyedia layanan inti
 *   Laravel/Fortify saat aplikasi melakukan bootstrap.
 *
 * Korelasi:
 *   - 6 ModuleServiceProvider (Catalog, Ordering, Payments, Pos, Pusat, Reporting)
 *     otomatis mendaftarkan namespace view, komponen Livewire 4, serta rute per modul.
 *   - FortifyServiceProvider mengatur aturan autentikasi internal (lockout, role, MFA).
 * ============================================================================
 */

use App\Modules\Catalog\CatalogServiceProvider;
use App\Modules\Ordering\OrderingServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Pos\PosServiceProvider;
use App\Modules\Pusat\PusatServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    // Modul Domain Bisnis (Arsitektur Modular)
    CatalogServiceProvider::class,
    OrderingServiceProvider::class,
    PaymentsServiceProvider::class,
    PosServiceProvider::class,
    PusatServiceProvider::class,
    ReportingServiceProvider::class,

    // Penyedia Layanan Inti & Autentikasi
    AppServiceProvider::class,
    FortifyServiceProvider::class,
];
