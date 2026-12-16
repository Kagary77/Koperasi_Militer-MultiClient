<?php

namespace App\Providers;

use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

/**
 * ============================================================================
 * SERVICE PROVIDER UTAMA APLIKASI (app/Providers/AppServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   1. Mendaftarkan `KoperasiContext` sebagai scoped singleton per request/job
 *      untuk menjamin isolasi multi-tenant yang aman.
 *   2. Mengaktifkan pencegahan N+1 query (`preventLazyLoading`) saat local/testing.
 *   3. Memaksa skema URL `https` di lingkungan produksi (Railway) agar seluruh
 *      aset Vite, signed URL verifikasi surel, dan endpoint Livewire konsisten HTTPS.
 * ============================================================================
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: satu instance per request/job, otomatis di-reset pada lifecycle berikutnya.
        $this->app->scoped(
            KoperasiContext::class,
            fn (): KoperasiContext => new KoperasiContext,
        );
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }
}
