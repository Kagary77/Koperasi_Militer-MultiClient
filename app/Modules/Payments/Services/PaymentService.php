<?php

namespace App\Modules\Payments\Services;

use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Sale;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * ============================================================================
 * LAYANAN ORKESTRASI PEMBAYARAN QRIS XENDIT (Modul Payments — UC-08)
 * ============================================================================
 * Fungsi:
 *   1. Membangkitkan atau mengembalikan QRIS dinamis aktif dari Xendit untuk
 *      Pesanan Online (`initiateForOrder`) dan Transaksi POS (`initiateForSale`).
 *   2. Menyelaraskan status tagihan langsung dari API Xendit (`syncStatus`) agar
 *      pengujian pada localhost Windows tetap lancar walau webhook belum terpapar.
 *   3. Menjalankan simulasi pelunasan resmi Xendit Sandbox (`simulateSandboxPayment`)
 *      khusus saat menggunakan kunci `xnd_development_*`.
 *
 * Korelasi:
 *   - Tabel DB : `payments`, `payment_events`, `audit_logs`.
 *   - Layanan  : XenditQrisGateway, XenditCredentialResolver, PaymentWebhookService.
 *   - Konsumen : Komponen Livewire `pos::terminal` & alur Checkout Pelanggan.
 * ============================================================================
 */
final class PaymentService
{
    public const MAX_GATEWAY_TRIES = 3;

    public const MAX_EXPIRY_SECONDS = 900; // Maksimal 15 menit (SRS v3.2 FR-PAY-01)

    public function __construct(
        private PaymentGateway $gateway,
        private XenditCredentialResolver $credentials,
        private PaymentWebhookService $webhooks,
        private AuditLogger $audit,
    ) {}

    /**
     * Membangkitkan atau mengembalikan QRIS dinamis aktif untuk Pesanan Online (UC-08).
     *
     * @throws PaymentException
     */
    public function initiateForOrder(Order $order): Payment
    {
        if (! $order->isPendingPayment()) {
            throw PaymentException::orderNotPayable();
        }

        $order->loadMissing('koperasi');
        $koperasi = $order->koperasi;
        $secretKey = $this->resolveConfiguredSecretKey($koperasi);

        // Lock terdistribusi mencegah 2 klik paralel menciptakan 2 QRIS ganda di Xendit
        return Cache::lock('payment-init:order:'.$order->id, 15)->block(10, function () use ($order, $koperasi, $secretKey): Payment {
            $existing = Payment::query()
                ->withoutGlobalScope('koperasi')
                ->where('order_id', $order->id)
                ->latest('id')
                ->first();

            if ($existing !== null && $existing->status === 'pending' && ! $existing->isExpired()) {
                return $existing;
            }

            if ($existing !== null && $existing->status === 'pending' && $existing->isExpired()) {
                $existing->forceFill(['status' => 'expired'])->save();
            }

            return $this->createDynamicQris(
                koperasi: $koperasi,
                secretKey: $secretKey,
                orderId: (int) $order->id,
                saleId: null,
                transactionNumber: (string) $order->order_number,
                amount: (int) $order->total_amount,
            );
        });
    }

    /**
     * Membangkitkan atau mengembalikan QRIS dinamis aktif untuk Transaksi POS QRIS (UC-08 / UC-14).
     *
     * @throws PaymentException
     */
    public function initiateForSale(Sale $sale): Payment
    {
        if ($sale->status !== 'open' || $sale->payment_method !== 'qris') {
            throw PaymentException::saleNotPayable();
        }

        $sale->loadMissing('koperasi');
        $koperasi = $sale->koperasi;
        $secretKey = $this->resolveConfiguredSecretKey($koperasi);

        return Cache::lock('payment-init:sale:'.$sale->id, 15)->block(10, function () use ($sale, $koperasi, $secretKey): Payment {
            $existing = Payment::query()
                ->withoutGlobalScope('koperasi')
                ->where('sale_id', $sale->id)
                ->latest('id')
                ->first();

            if ($existing !== null && $existing->status === 'pending' && ! $existing->isExpired()) {
                return $existing;
            }

            if ($existing !== null && $existing->status === 'pending' && $existing->isExpired()) {
                $existing->forceFill(['status' => 'expired'])->save();
            }

            return $this->createDynamicQris(
                koperasi: $koperasi,
                secretKey: $secretKey,
                orderId: null,
                saleId: (int) $sale->id,
                transactionNumber: (string) $sale->invoice_number,
                amount: (int) $sale->total_amount,
            );
        });
    }

    /**
     * Memeriksa status pembayaran QRIS langsung ke API Xendit (`GET /qr_codes/{id}/payments`).
     * Jika Xendit melaporkan `SUCCEEDED`, langsung menyelesaikan transaksi secara idempoten.
     */
    public function syncStatus(Payment $payment): Payment
    {
        $fresh = $payment->fresh(['koperasi', 'sale', 'order']) ?? $payment;

        if ($fresh->status !== 'pending' || empty($fresh->provider_payment_id)) {
            return $fresh;
        }

        $secretKey = $this->credentials->secretKey($fresh->koperasi);
        if ($secretKey === '') {
            return $fresh;
        }

        try {
            $latest = $this->gateway->fetchLatestPayment((string) $fresh->provider_payment_id, $secretKey);
        } catch (GatewayUnavailableException) {
            return $fresh;
        }

        if (! is_array($latest)) {
            return $fresh;
        }

        $remoteStatus = strtoupper((string) ($latest['status'] ?? ''));
        $providerEventId = trim((string) ($latest['id'] ?? ''));

        if (in_array($remoteStatus, ['SUCCEEDED', 'COMPLETED'], true) && $providerEventId !== '') {
            $this->webhooks->settleFromApiSync(
                payment: $fresh,
                providerEventId: $providerEventId,
                payload: $latest,
            );
        }

        return $fresh->fresh(['koperasi', 'sale', 'order']) ?? $fresh;
    }

    /**
     * Menjalankan simulasi pembayaran QRIS resmi pada Xendit Sandbox untuk pengujian POS/Checkout,
     * lalu langsung menyinkronkan status pelunasan secara idempoten.
     *
     * @throws PaymentException
     */
    public function simulateSandboxPayment(Payment $payment): Payment
    {
        $fresh = $payment->fresh(['koperasi', 'sale', 'order']) ?? $payment;

        if ($fresh->status !== 'pending' || empty($fresh->provider_payment_id)) {
            return $fresh;
        }

        $secretKey = $this->resolveConfiguredSecretKey($fresh->koperasi);
        if (! $this->gateway->isSandboxKey($secretKey)) {
            throw PaymentException::sandboxSimulationNotAllowed();
        }

        try {
            $simulated = $this->gateway->simulateSandboxPayment(
                providerPaymentId: (string) $fresh->provider_payment_id,
                amount: (int) $fresh->amount,
                secretKey: $secretKey,
            );
        } catch (GatewayUnavailableException) {
            throw PaymentException::gatewayUnavailable();
        }

        $providerEventId = trim((string) ($simulated['id'] ?? ''));
        $remoteStatus = strtoupper((string) ($simulated['status'] ?? ''));

        if (in_array($remoteStatus, ['SUCCEEDED', 'COMPLETED'], true) && $providerEventId !== '') {
            $this->webhooks->settleFromApiSync(
                payment: $fresh,
                providerEventId: $providerEventId,
                payload: $simulated,
            );

            return $fresh->fresh(['koperasi', 'sale', 'order']) ?? $fresh;
        }

        return $this->syncStatus($fresh);
    }

    /**
     * Mengecek apakah koperasi terkait sedang memakai kunci Xendit Sandbox (`xnd_development_*`).
     */
    public function isSandboxFor(?Koperasi $koperasi): bool
    {
        return $this->gateway->isSandboxKey($this->credentials->secretKey($koperasi));
    }

    /**
     * Menjalankan pemanggilan API pembuatan QRIS DI LUAR transaksi database dengan retry otomatis.
     *
     * @throws PaymentException
     */
    private function createDynamicQris(
        Koperasi $koperasi,
        string $secretKey,
        ?int $orderId,
        ?int $saleId,
        string $transactionNumber,
        int $amount,
    ): Payment {
        $paymentReference = 'QR-'.now()->format('ymd').'-'.strtoupper(Str::random(10));
        $expirySeconds = min(
            self::MAX_EXPIRY_SECONDS,
            max(60, (int) config('services.xendit.qris_expiry_seconds', self::MAX_EXPIRY_SECONDS)),
        );

        $request = new PaymentChargeRequest(
            paymentReference: $paymentReference,
            transactionNumber: $transactionNumber,
            amount: $amount,
            koperasiName: (string) $koperasi->name,
            secretKey: $secretKey,
            expiresInSeconds: $expirySeconds,
        );

        // Pemanggilan jaringan ke Xendit selalu dilakukan DI LUAR transaksi DB agar tidak menahan lock MariaDB
        try {
            /** @var QrisCharge $charge */
            $charge = retry(
                times: self::MAX_GATEWAY_TRIES,
                callback: fn (): QrisCharge => $this->gateway->createQrisCharge($request),
                sleepMilliseconds: 250,
                when: fn (Throwable $e): bool => $e instanceof GatewayUnavailableException,
            );
        } catch (GatewayUnavailableException) {
            $this->audit->record(
                action: 'payment_gateway_unavailable',
                modelType: Payment::class,
                modelId: null,
                oldValues: null,
                newValues: [
                    'transaction_number' => $transactionNumber,
                    'tries' => self::MAX_GATEWAY_TRIES,
                    'provider' => $this->gateway->name(),
                ],
                koperasiId: (int) $koperasi->id,
                actorType: 'system',
            );

            throw PaymentException::gatewayUnavailable();
        }

        $payment = new Payment;
        $payment->forceFill([
            'koperasi_id' => $koperasi->id,
            'order_id' => $orderId,
            'sale_id' => $saleId,
            'provider' => $this->gateway->name(),
            'payment_reference' => $paymentReference,
            'provider_payment_id' => $charge->providerPaymentId,
            'qris_payload' => $charge->qrisPayload,
            'amount' => $amount,
            'status' => 'pending',
            'expired_at' => $charge->expiresAt,
            'paid_at' => null,
        ])->save();

        $this->audit->record(
            action: 'payment_qris_created',
            modelType: Payment::class,
            modelId: $payment->id,
            oldValues: null,
            newValues: [
                'provider' => $this->gateway->name(),
                'payment_reference' => $paymentReference,
                'provider_payment_id' => $charge->providerPaymentId,
                'transaction_number' => $transactionNumber,
                'amount' => $amount,
            ],
            koperasiId: (int) $koperasi->id,
            actorType: 'system',
        );

        return $payment;
    }

    /**
     * Memastikan unit koperasi dan kunci API Xendit (override maupun default .env) tersedia.
     */
    private function resolveConfiguredSecretKey(?Koperasi $koperasi): string
    {
        if (! $koperasi instanceof Koperasi) {
            throw PaymentException::gatewayNotConfigured();
        }

        $secretKey = $this->credentials->secretKey($koperasi);
        if ($secretKey === '') {
            throw PaymentException::gatewayNotConfigured();
        }

        return $secretKey;
    }
}
