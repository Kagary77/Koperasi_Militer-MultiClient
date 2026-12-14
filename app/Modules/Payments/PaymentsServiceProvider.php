<?php

namespace App\Modules\Payments;

use App\Modules\ModuleServiceProvider;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Gateways\XenditQrisGateway;

/**
 * ============================================================================
 * SERVICE PROVIDER MODUL PAYMENTS (app/Modules/Payments/PaymentsServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Mengikat antarmuka PaymentGateway ke implementasi resmi XenditQrisGateway
 *   serta memuat rute webhook modul Payments secara otomatis via ModuleServiceProvider.
 *
 * Korelasi:
 *   - Didaftarkan di bootstrap/providers.php.
 *   - Konfigurasi base_url & api_version dibaca dari config/services.php ('services.xendit.*').
 *   - Dikonsumsi oleh PaymentService dan komponen Livewire POS/Checkout.
 * ============================================================================
 */
final class PaymentsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            PaymentGateway::class,
            fn (): XenditQrisGateway => new XenditQrisGateway(
                baseUrl: (string) config('services.xendit.base_url', 'https://api.xendit.co'),
                apiVersion: (string) config('services.xendit.api_version', '2022-07-31'),
            ),
        );
    }

    protected function moduleAlias(): string
    {
        return 'payments';
    }
}
