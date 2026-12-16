<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;

/**
 * ============================================================================
 * KONTRAK PAYMENT GATEWAY QRIS (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan antarmuka standar penyedia pembayaran QRIS dinamis agar
 *   PaymentService tetap terisolasi dari detail protokol HTTP penyedia tertentu
 *   dan mudah diuji secara otomatis.
 *
 * Korelasi:
 *   - Diimplementasikan oleh : App\Modules\Payments\Gateways\XenditQrisGateway.
 *   - Didaftarkan pada       : App\Modules\Payments\PaymentsServiceProvider.
 *   - Dikonsumsi oleh        : App\Modules\Payments\Services\PaymentService.
 * ============================================================================
 */
interface PaymentGateway
{
    /**
     * Membangkitkan QRIS dinamis baru di penyedia pembayaran (Xendit POST /qr_codes).
     *
     * @throws GatewayUnavailableException
     * @throws PaymentException
     */
    public function createQrisCharge(PaymentChargeRequest $request): QrisCharge;

    /**
     * Mengambil data transaksi pelunasan terbaru untuk sebuah QR Code (GET /qr_codes/{id}/payments).
     * Mengembalikan null jika pembeli belum melakukan pembayaran.
     *
     * @return array<string, mixed>|null
     *
     * @throws GatewayUnavailableException
     */
    public function fetchLatestPayment(string $providerPaymentId, string $secretKey): ?array;

    /**
     * Memicu simulasi pembayaran QRIS resmi pada lingkungan Xendit Sandbox
     * (POST /qr_codes/{id}/payments/simulate). Hanya sah untuk kunci xnd_development_*.
     *
     * @return array<string, mixed>
     *
     * @throws GatewayUnavailableException
     * @throws PaymentException
     */
    public function simulateSandboxPayment(string $providerPaymentId, int $amount, string $secretKey): array;

    /**
     * Nama pengenal penyedia pembayaran (disimpan ke kolom `payments.provider`).
     */
    public function name(): string;

    /**
     * Memeriksa apakah Secret Key yang diberikan termasuk mode Sandbox/Development.
     */
    public function isSandboxKey(string $secretKey): bool;
}
