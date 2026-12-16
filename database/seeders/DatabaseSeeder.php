<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * ============================================================================
 * ORKESTRATOR SEEDER UTAMA (database/seeders/DatabaseSeeder.php)
 * ============================================================================
 * Fungsi:
 *   Menjalankan hanya data master wajib aplikasi secara bersih tanpa menyisipkan
 *   data dummy (koperasi fiktif, produk palsu, maupun akun pelanggan palsu).
 * ============================================================================
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GlobalSettingSeeder::class,
            UnitSeeder::class,
            MasterCategorySeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
