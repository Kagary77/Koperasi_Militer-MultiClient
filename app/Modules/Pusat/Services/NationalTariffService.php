<?php

namespace App\Modules\Pusat\Services;

use App\Models\GlobalSetting;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * LAYANAN PENGATURAN TARIF & PARAMETER NASIONAL (Modul Pusat)
 * ============================================================================
 * Fungsi:
 *   Menyimpan dan membaca parameter pajak/biaya nasional (PPN, biaya layanan,
 *   biaya platform tetap, dan minimum nominal pesanan) secara persisten di
 *   tabel `global_settings` dengan lapisan cache untuk pembacaan cepat.
 *
 * Korelasi:
 *   - Tabel DB: `global_settings` (kunci 'national_tariffs'), `audit_logs`.
 *   - Model: App\Models\GlobalSetting.
 *   - Seeder terkait: Database\Seeders\GlobalSettingSeeder (mengisi nilai awal).
 *   - Konsumen: Komponen Livewire `pusat::global-settings-manager` dan layanan
 *     Checkout pada modul Ordering saat membentuk snapshot pajak/biaya order.
 * ============================================================================
 */
final class NationalTariffService
{
    public const SETTING_KEY = 'national_tariffs';

    public const CACHE_KEY = 'pusat:national_tariffs:v2';

    public function __construct(
        private AuditLogger $audit,
    ) {}

    /**
     * Mengambil konfigurasi tarif nasional aktif dari cache, atau fallback membaca tabel global_settings.
     *
     * @return array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int}
     */
    public function current(): array
    {
        /** @var array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int} */
        return Cache::remember(self::CACHE_KEY, now()->addHours(6), function (): array {
            $record = GlobalSetting::query()->find(self::SETTING_KEY);

            if ($record instanceof GlobalSetting && is_array($record->value)) {
                return $this->normalize($record->value);
            }

            return $this->defaults();
        });
    }

    /**
     * Memperbarui tarif nasional secara atomik ke tabel `global_settings`,
     * menyegarkan cache, dan mencatat audit trail.
     *
     * @param  array{ppn_rate: float|int|string, service_fee_rate: float|int|string, platform_fee_flat: int|string, min_order_amount: int|string}  $input
     * @return array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int}
     */
    public function update(array $input, User $actor): array
    {
        return DB::transaction(function () use ($input, $actor): array {
            $oldValues = $this->current();
            $newValues = $this->normalize($input);

            $setting = GlobalSetting::query()->find(self::SETTING_KEY) ?? new GlobalSetting;
            $setting->forceFill([
                'key' => self::SETTING_KEY,
                'value' => $newValues,
            ])->save();

            // Perbarui cache segera setelah penyimpanan database berhasil
            Cache::put(self::CACHE_KEY, $newValues, now()->addHours(6));

            $this->audit->record(
                action: 'national_tariff_updated',
                modelType: GlobalSetting::class,
                modelId: null,
                oldValues: $oldValues,
                newValues: $newValues,
                koperasiId: null,
                userId: (int) $actor->id,
                actorType: 'user',
            );

            return $newValues;
        });
    }

    /**
     * Menghapus cache tarif nasional (berguna saat seeder atau pengujian memperbarui DB langsung).
     */
    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Menormalkan tipe data angka agar konsisten lintas PHP & JSON database.
     *
     * @param  array<string, mixed>  $raw
     * @return array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int}
     */
    private function normalize(array $raw): array
    {
        $defaults = $this->defaults();

        return [
            'ppn_rate' => round(max(0.0, min(100.0, (float) ($raw['ppn_rate'] ?? $defaults['ppn_rate']))), 2),
            'service_fee_rate' => round(max(0.0, min(100.0, (float) ($raw['service_fee_rate'] ?? $defaults['service_fee_rate']))), 2),
            'platform_fee_flat' => max(0, (int) ($raw['platform_fee_flat'] ?? $defaults['platform_fee_flat'])),
            'min_order_amount' => max(0, (int) ($raw['min_order_amount'] ?? $defaults['min_order_amount'])),
        ];
    }

    /**
     * Nilai bawaan parameter nasional apabila tabel global_settings belum terisi.
     *
     * @return array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int}
     */
    private function defaults(): array
    {
        return [
            'ppn_rate' => 11.0,
            'service_fee_rate' => 0.0,
            'platform_fee_flat' => 0,
            'min_order_amount' => 0,
        ];
    }
}
