<?php

namespace App\Modules\Payments\Data;

/**
 * ============================================================================
 * DTO PERMINTAAN PEMBUATAN QRIS (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Objek data immutable yang membawa seluruh parameter bersih untuk membuat
 *   tagihan QRIS dinamis pada PaymentGateway (XenditQrisGateway).
 *
 * Korelasi:
 *   - Dibentuk oleh : App\Modules\Payments\Services\PaymentService.
 *   - Diterima oleh : App\Modules\Payments\Gateways\XenditQrisGateway::createQrisCharge().
 * ============================================================================
 */
final readonly class PaymentChargeRequest
{
    public function __construct(
        public string $paymentReference,
        public string $transactionNumber,
        public int $amount,
        public string $koperasiName,
        public string $secretKey,
        public int $expiresInSeconds = 900,
    ) {}
}
