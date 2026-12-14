<?php

namespace Database\Seeders;

use App\Models\GlobalSetting;
use App\Modules\Pusat\Services\NationalTariffService;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 * SEEDER PENGATURAN NASIONAL AWAL (database/seeders/GlobalSettingSeeder.php)
 * ============================================================================
 * Fungsi:
 *   Mengisi nilai bawaan parameter tarif nasional pada tabel `global_settings`
 *   secara idempoten (aman dijalankan berulang tanpa menimpa pengaturan baru
 *   yang telah diubah Super Admin di Portal Pusat).
 *
 * Korelasi:
 *   - Kunci `NationalTariffService::SETTING_KEY` ('national_tariffs') dibaca
 *     langsung oleh `pusat::global-settings-manager` dan layanan Checkout.
 * ============================================================================
 */
class GlobalSettingSeeder extends Seeder
{
    public function run(): void
    {
        $setting = GlobalSetting::query()->find(NationalTariffService::SETTING_KEY);

        // Hanya inisialisasi jika belum ada agar konfigurasi Super Admin tidak tertimpa saat re-seed
        if ($setting === null) {
            $setting = new GlobalSetting;
            $setting->forceFill([
                'key' => NationalTariffService::SETTING_KEY,
                'value' => [
                    'ppn_rate' => 11.0,
                    'service_fee_rate' => 0.0,
                    'platform_fee_flat' => 0,
                    'min_order_amount' => 0,
                ],
            ])->save();
        }

        // Bersihkan cache tarif agar pembacaan berikutnya langsung mengambil nilai database terbaru
        app(NationalTariffService::class)->clearCache();
    }
}
