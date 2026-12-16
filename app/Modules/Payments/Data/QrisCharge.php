<?php

namespace App\Modules\Payments\Data;

use Carbon\CarbonInterface;

/**
 * ============================================================================
 * DTO HASIL PEMBUATAN QRIS (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Objek data immutable yang menyimpan hasil resmi pembuatan QRIS dari Xendit:
 *   ID QR Code (`providerPaymentId`, mis. `qr_...`), string QRIS (`qrisPayload`),
 *   serta waktu kedaluwarsa (`expiresAt`).
 *
 * Korelasi:
 *   - Dikembalikan oleh : XenditQrisGateway::createQrisCharge().
 *   - Disimpan ke tabel : `payments` oleh PaymentService.
 * ============================================================================
 */
final readonly class QrisCharge
{
    public function __construct(
        public string $providerPaymentId,
        public string $qrisPayload,
        public CarbonInterface $expiresAt,
    ) {}
}
