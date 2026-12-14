<?php

namespace App\Modules\Pusat;

use App\Modules\ModuleServiceProvider;

/**
 * ============================================================================
 * SERVICE PROVIDER MODUL PUSAT (app/Modules/Pusat/PusatServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Menghubungkan modul Pusat ke siklus hidup Laravel melalui kelas induk
 *   App\Modules\ModuleServiceProvider.
 *
 * Korelasi:
 *   - Mewarisi ModuleServiceProvider dengan alias 'pusat' sehingga otomatis:
 *     1. Mendaftarkan Blade views pada app/Modules/Pusat/resources/views (prefix 'pusat::').
 *     2. Mendaftarkan komponen Livewire 4 pada .../resources/views/livewire (prefix 'pusat::').
 *   - Dipanggil dari bootstrap/providers.php dan dikonsumsi oleh routes/pusat.php.
 * ============================================================================
 */
final class PusatServiceProvider extends ModuleServiceProvider
{
    /**
     * Registrasi binding kontainer khusus modul Pusat (jika diperlukan di masa depan).
     */
    public function register(): void
    {
        // Layanan Pusat (KoperasiManagementService, GlobalCategoryService, NationalTariffService)
        // di-resolve otomatis melalui Laravel Dependency Injection.
    }

    /**
     * Alias resmi modul yang menjadi prefix view & Livewire: 'pusat::...'.
     */
    protected function moduleAlias(): string
    {
        return 'pusat';
    }
}
