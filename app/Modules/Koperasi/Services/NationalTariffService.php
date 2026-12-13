<?php

namespace App\Modules\Koperasi\Services;

use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class NationalTariffService
{
    public const CACHE_KEY = 'pusat:national_tariffs:v1';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Mengambil konfigurasi tarif nasional aktif.
     *
     * @return array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int}
     */
    public function current(): array
    {
        $stored = Cache::get(self::CACHE_KEY);

        return is_array($stored) ? array_merge($this->defaults(), $stored) : $this->defaults();
    }

    /**
     * Memperbarui tarif nasional secara atomik dan mencatat audit trail.
     *
     * @param  array{ppn_rate: float|int|string, service_fee_rate: float|int|string, platform_fee_flat: int|string, min_order_amount: int|string}  $input
     * @return array{ppn_rate: float, service_fee_rate: float, platform_fee_flat: int, min_order_amount: int}
     */
    public function update(array $input, User $actor): array
    {
        return DB::transaction(function () use ($input, $actor): array {
            $oldValues = $this->current();

            $newValues = [
                'ppn_rate' => round((float) $input['ppn_rate'], 2),
                'service_fee_rate' => round((float) $input['service_fee_rate'], 2),
                'platform_fee_flat' => max(0, (int) $input['platform_fee_flat']),
                'min_order_amount' => max(0, (int) $input['min_order_amount']),
            ];

            Cache::forever(self::CACHE_KEY, $newValues);

            $this->audit->record(
                action: 'national_tariff_updated',
                modelType: self::class,
                modelId: 1,
                oldValues: $oldValues,
                newValues: $newValues,
                actorType: 'user',
                koperasiId: null,
            );

            return $newValues;
        });
    }

    /**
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