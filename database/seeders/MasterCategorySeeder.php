<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * ============================================================================
 * SEEDER MASTER KATEGORI GLOBAL (database/seeders/MasterCategorySeeder.php)
 * ============================================================================
 * Fungsi:
 *   Menyediakan kategori produk standar nasional (`categories.koperasi_id = NULL`)
 *   secara idempoten yang dapat langsung dipakai oleh seluruh unit koperasi.
 *
 * Korelasi:
 *   - Dikelola lebih lanjut oleh Super Admin melalui `pusat::global-settings-manager`.
 * ============================================================================
 */
class MasterCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Beras & Biji-bijian',
            'Minyak Goreng',
            'Gula & Garam',
            'Telur & Protein',
            'Mie & Makanan Instan',
            'Minuman',
            'Kebutuhan Rumah Tangga',
            'Bumbu Dapur',
        ];

        foreach ($categories as $name) {
            $slug = Str::slug($name);

            $category = Category::query()
                ->whereNull('koperasi_id')
                ->where('slug', $slug)
                ->first() ?? new Category;

            $category->forceFill([
                'koperasi_id' => null,
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
            ])->save();
        }
    }
}
