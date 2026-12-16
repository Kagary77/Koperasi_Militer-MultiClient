<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 * SEEDER MASTER SATUAN PRODUK (database/seeders/UnitSeeder.php)
 * ============================================================================
 * Fungsi:
 *   Menyediakan daftar satuan dasar produk (`units`) secara idempoten agar
 *   Admin Koperasi dapat langsung menginput katalog produk setelah onboarding.
 * ============================================================================
 */
class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = ['pcs', 'kg', 'liter', 'dus', 'pack'];

        foreach ($units as $name) {
            $unit = Unit::query()->where('name', $name)->first() ?? new Unit;

            $unit->forceFill([
                'name' => $name,
                'is_active' => true,
            ])->save();
        }
    }
}
