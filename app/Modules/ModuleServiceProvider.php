<?php

namespace App\Modules;

use App\Support\Routing\PortalRoutes;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use ReflectionClass;

/**
 * ============================================================================
 * SERVICE PROVIDER INDUK ARSITEKTUR MODULAR (app/Modules/ModuleServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Menyediakan mekanisme bootstrap seragam bagi seluruh 6 modul domain
 *   (Catalog, Ordering, Payments, Pos, Pusat, Reporting) untuk otomatis:
 *   1. Mendaftarkan Blade views (`resources/views`) di bawah namespace modul.
 *   2. Mendaftarkan komponen Livewire 4 (`resources/views/livewire`) di bawah
 *      namespace modul yang sama (`catalog::`, `ordering::`, `pusat::`, dll.).
 *   3. Memuat berkas rute modular per portal tanpa menggandakan prefix/nama rute.
 *
 * Korelasi:
 *   - Diwarisi oleh : CatalogServiceProvider, OrderingServiceProvider,
 *                     PaymentsServiceProvider, PosServiceProvider,
 *                     PusatServiceProvider, ReportingServiceProvider.
 *   - Routing       :
 *       * `routes/web.php`      -> dibungkus `PortalRoutes::web()`.
 *       * `routes/customer.php` -> dibungkus `PortalRoutes::customer()` (prefix nama `customer.`).
 *       * `routes/koperasi.php` & `routes/pusat.php` -> dimuat langsung via `loadRoutesFrom()`
 *         karena berkas rute modul tersebut sudah memanggil `PortalRoutes::koperasi()` / `pusat()` sendiri.
 * ============================================================================
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Alias unik modul yang dipakai sebagai namespace view & Livewire (mis. 'catalog', 'ordering').
     */
    abstract protected function moduleAlias(): string;

    public function boot(): void
    {
        $alias = $this->moduleAlias();
        $viewsPath = $this->modulePath('resources/views');
        $livewirePath = $this->modulePath('resources/views/livewire');

        // 1. Registrasi Blade Views modul (jika direktori tersedia)
        if (is_dir($viewsPath)) {
            $this->loadViewsFrom($viewsPath, $alias);
        }

        // 2. Registrasi Namespace Komponen Livewire 4 modul (jika direktori tersedia)
        if (is_dir($livewirePath)) {
            Livewire::addNamespace(
                namespace: $alias,
                viewPath: $livewirePath,
            );
        }

        // 3. Registrasi Rute Modular per Portal (dilewati jika route sedang di-cache)
        if (! $this->app->routesAreCached()) {
            $this->loadModuleRoutes();
        }
    }

    /**
     * Memuat seluruh file rute portal yang tersedia pada direktori `routes/` modul terkait.
     */
    protected function loadModuleRoutes(): void
    {
        // Rute web & customer modul belum membungkus PortalRoutes di dalam filenya
        $wrappedRoutes = [
            'web.php' => static fn (string $file) => PortalRoutes::web($file),
            'customer.php' => static fn (string $file) => PortalRoutes::customer($file),
        ];

        foreach ($wrappedRoutes as $filename => $registrar) {
            $routeFile = $this->modulePath('routes/'.$filename);

            if (is_file($routeFile)) {
                $registrar($routeFile);
            }
        }

        // Rute koperasi & pusat modul sudah mendeklarasikan PortalRoutes sendiri -> muat langsung
        foreach (['koperasi.php', 'pusat.php'] as $filename) {
            $routeFile = $this->modulePath('routes/'.$filename);

            if (is_file($routeFile)) {
                $this->loadRoutesFrom($routeFile);
            }
        }
    }

    /**
     * Mengembalikan path absolut terhadap direktori akar modul anak yang mewarisi kelas ini.
     */
    protected function modulePath(string $subPath = ''): string
    {
        $fileName = (new ReflectionClass($this))->getFileName();
        $baseDir = dirname((string) $fileName);

        if ($subPath === '') {
            return $baseDir;
        }

        return $baseDir.DIRECTORY_SEPARATOR.ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subPath), DIRECTORY_SEPARATOR);
    }
}
