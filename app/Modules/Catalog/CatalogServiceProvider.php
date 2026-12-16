<?php

namespace App\Modules\Catalog;

use App\Modules\ModuleServiceProvider;

/**
 * ============================================================================
 * SERVICE PROVIDER MODUL CATALOG (app/Modules/Catalog/CatalogServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Menghubungkan modul Catalog (katalog produk, kategori, foto WebP, dan
 *   manajemen stok) ke siklus hidup aplikasi melalui `ModuleServiceProvider`.
 *
 * Korelasi:
 *   - Didaftarkan pada `bootstrap/providers.php`.
 *   - Alias `'catalog'` otomatis mendaftarkan:
 *       1. Blade views pada `app/Modules/Catalog/resources/views` (`catalog::...`).
 *       2. Komponen Livewire 4 pada `.../resources/views/livewire`:
 *          - `catalog::product-manager` (Portal Koperasi — UC-12 & UC-13).
 *          - `catalog::storefront` (Portal Pelanggan — UC-03).
 *       3. Berkas rute `routes/koperasi.php` dan `routes/customer.php`.
 * ============================================================================
 */
final class CatalogServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Seluruh layanan Catalog (ProductStockService, ProductPhotoStore,
        // CartInvalidationService, PublicCatalogQuery) di-resolve otomatis oleh container.
    }

    protected function moduleAlias(): string
    {
        return 'catalog';
    }
}
