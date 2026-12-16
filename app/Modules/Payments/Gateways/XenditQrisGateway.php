<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * ============================================================================
 * ADAPTER RESMI XENDIT QR CODES API (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Berkomunikasi langsung dengan REST API Xendit (versi 2022-07-31) untuk:
 *   1. Membuat QRIS dinamis (`POST /qr_codes`).
 *   2. Memeriksa status pembayaran QRIS terbaru (`GET /qr_codes/{qr_id}/payments`).
 *   3. Menjalankan simulasi pembayaran resmi Xendit Sandbox (`POST /qr_codes/{qr_id}/payments/simulate`).
 *
 * Korelasi:
 *   - Mengimplementasikan : App\Modules\Payments\Contracts\PaymentGateway.
 *   - Di-bind pada        : App\Modules\Payments\PaymentsServiceProvider.
 *   - Konfigurasi         : config/services.php ('services.xendit.*').
 * ============================================================================
 */
final class XenditQrisGateway implements PaymentGateway
{
    public function __construct(
        private string $baseUrl = 'https://api.xendit.co',
        private string $apiVersion = '2022-07-31',
    ) {}

    /**
     * Membuat QRIS dinamis melalui endpoint resmi Xendit `POST /qr_codes`.
     */
    public function createQrisCharge(PaymentChargeRequest $request): QrisCharge
    {
        $expiresAt = CarbonImmutable::now('UTC')->addSeconds($request->expiresInSeconds);

        try {
            $response = $this->client($request->secretKey)
                ->withHeaders([
                    'Idempotency-key' => $request->paymentReference,
                ])
                ->post('/qr_codes', [
                    'reference_id' => $request->paymentReference,
                    'type' => 'DYNAMIC',
                    'currency' => 'IDR',
                    'amount' => $request->amount,
                    'expires_at' => $expiresAt->toIso8601String(),
                    'metadata' => [
                        'transaction_number' => $request->transactionNumber,
                        'koperasi_name' => $request->koperasiName,
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new GatewayUnavailableException('Gagal terhubung ke server Xendit: '.$e->getMessage(), 0, $e);
        }

        // Kesalahan server Xendit (5xx) atau rate-limit (429) layak dicoba ulang oleh PaymentService
        if ($response->serverError() || $response->status() === 429) {
            throw new GatewayUnavailableException("Xendit mengembalikan status HTTP {$response->status()}.");
        }

        // Kesalahan klien (4xx: API Key salah, nominal tidak valid, dll.) langsung ditolak tanpa retry
        if ($response->failed()) {
            $message = (string) ($response->json('message') ?? $response->json('error_code') ?? "HTTP {$response->status()}");

            throw PaymentException::gatewayRejected($message);
        }

        $qrId = trim((string) $response->json('id', ''));
        $qrString = trim((string) $response->json('qr_string', ''));
        $rawExpiresAt = $response->json('expires_at');

        if ($qrId === '' || $qrString === '') {
            throw new GatewayUnavailableException('Respons pembuatan QRIS dari Xendit tidak lengkap.');
        }

        $resolvedExpiry = is_string($rawExpiresAt) && $rawExpiresAt !== ''
            ? CarbonImmutable::parse($rawExpiresAt)
            : $expiresAt;

        return new QrisCharge(
            providerPaymentId: $qrId,
            qrisPayload: $qrString,
            expiresAt: $resolvedExpiry,
        );
    }

    /**
     * Memeriksa riwayat pembayaran masuk untuk QR Code tertentu dari API Xendit.
     * Berguna untuk sinkronisasi status secara manual/polling pada lingkungan lokal tanpa ngrok.
     *
     * @return array<string, mixed>|null
     */
    public function fetchLatestPayment(string $providerPaymentId, string $secretKey): ?array
    {
        try {
            $response = $this->client($secretKey)
                ->get("/qr_codes/{$providerPaymentId}/payments");
        } catch (ConnectionException $e) {
            throw new GatewayUnavailableException('Gagal memeriksa status pembayaran ke Xendit.', 0, $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw new GatewayUnavailableException("Xendit mengembalikan status HTTP {$response->status()}.");
        }

        if ($response->failed()) {
            return null;
        }

        $items = $response->json('data');
        if (! is_array($items) || $items === []) {
            return null;
        }

        // Prioritaskan catatan pembayaran yang sudah SUCCEEDED/COMPLETED
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $status = strtoupper((string) ($item['status'] ?? ''));
            if (in_array($status, ['SUCCEEDED', 'COMPLETED'], true)) {
                return $item;
            }
        }

        return is_array($items[0]) ? $items[0] : null;
    }

    /**
     * Memanggil endpoint simulasi pembayaran resmi Xendit Sandbox (`POST /qr_codes/{id}/payments/simulate`).
     * Hanya diizinkan apabila Secret Key diawali `xnd_development_`.
     *
     * @return array<string, mixed>
     */
    public function simulateSandboxPayment(string $providerPaymentId, int $amount, string $secretKey): array
    {
        if (! $this->isSandboxKey($secretKey)) {
            throw PaymentException::sandboxSimulationNotAllowed();
        }

        try {
            $response = $this->client($secretKey)
                ->post("/qr_codes/{$providerPaymentId}/payments/simulate", [
                    'amount' => $amount,
                ]);
        } catch (ConnectionException $e) {
            throw new GatewayUnavailableException('Gagal menghubungi endpoint simulasi Xendit Sandbox.', 0, $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw new GatewayUnavailableException("Simulasi Xendit Sandbox mengembalikan HTTP {$response->status()}.");
        }

        if ($response->failed()) {
            $message = (string) ($response->json('message') ?? $response->json('error_code') ?? "HTTP {$response->status()}");

            throw PaymentException::gatewayRejected($message);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    public function name(): string
    {
        return 'xendit';
    }

    public function isSandboxKey(string $secretKey): bool
    {
        return str_starts_with(trim($secretKey), 'xnd_development_');
    }

    /**
     * Membangun klien HTTP terstandar dengan Basic Auth Xendit, header api-version, dan batas waktu aman.
     */
    private function client(string $secretKey): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withBasicAuth($secretKey, '')
            ->withHeaders([
                'api-version' => $this->apiVersion,
            ])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }
}
