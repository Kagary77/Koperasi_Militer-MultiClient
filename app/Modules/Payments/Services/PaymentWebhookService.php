<?php

namespace App\Modules\Payments\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMutation;
use App\Modules\Catalog\Events\CatalogChanged;
use App\Modules\Catalog\Services\CartInvalidationService;
use App\Modules\Ordering\Notifications\OrderStatusChangedNotification;
use App\Modules\Payments\Events\PaymentSettled;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ============================================================================
 * LAYANAN PEMROSESAN WEBHOOK & SETTLEMENT XENDIT (Modul Payments — UC-09)
 * ============================================================================
 * Fungsi:
 *   1. Memverifikasi header `x-callback-token` Xendit dan memvalidasi nominal
 *      tagihan atas payload webhook `qr.payment`.
 *   2. Menjamin idempotensi ketat melalui `payment_events.provider_event_id`
 *      khusus event terverifikasi (`signature_valid = true`), sekaligus mencegah
 *      serangan Event ID Poisoning dari permintaan bertoken tidak valid.
 *   3. Menyelesaikan Pesanan Online (status `paid` + notifikasi Email & DB)
 *      dan Transaksi POS QRIS (pemotongan stok atomik + status `paid`, atau
 *      `voided` untuk SOP refund manual apabila stok habis).
 *   4. Membatalkan otomatis tagihan QRIS kedaluwarsa 15 menit (dipanggil Scheduler).
 *
 * Korelasi:
 *   - Controller pemanggil : XenditWebhookController (`POST /webhooks/xendit`).
 *   - Scheduler pemanggil  : ExpirePendingPaymentsCommand (`payments:expire-pending`).
 *   - Layanan terkait      : WebhookSignatureVerifier, CartInvalidationService,
 *                            OrderStatusChangedNotification, AuditLogger.
 * ============================================================================
 */
final class PaymentWebhookService
{
    public function __construct(
        private WebhookSignatureVerifier $verifier,
        private CartInvalidationService $cartInvalidation,
        private AuditLogger $audit,
    ) {}

    /**
     * Memproses payload webhook QRIS resmi dari Xendit (`event: qr.payment`).
     *
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, code: string, message: string}
     */
    public function handleXenditWebhook(?string $callbackToken, array $payload): array
    {
        $parsed = $this->parseXenditPayload($payload);

        if (
            $parsed['provider_event_id'] === ''
            || ($parsed['payment_reference'] === '' && $parsed['provider_payment_id'] === '')
            || $parsed['normalized_status'] === null
        ) {
            return [
                'http_status' => 422,
                'code' => 'invalid_payload',
                'message' => 'Payload webhook Xendit tidak lengkap atau status tidak dikenali.',
            ];
        }

        // Cari rekaman pembayaran lintas tenant berdasarkan reference_id atau provider_payment_id (qr_id)
        $payment = Payment::query()
            ->withoutGlobalScope('koperasi')
            ->with('koperasi')
            ->when(
                $parsed['payment_reference'] !== '',
                fn ($q) => $q->where('payment_reference', $parsed['payment_reference']),
                fn ($q) => $q->where('provider_payment_id', $parsed['provider_payment_id']),
            )
            ->first();

        if (! $payment instanceof Payment || $payment->koperasi === null) {
            return [
                'http_status' => 404,
                'code' => 'payment_not_found',
                'message' => 'Referensi pembayaran tidak ditemukan.',
            ];
        }

        // 1. Verifikasi header resmi x-callback-token Xendit (override koperasi atau default .env)
        if (! $this->verifier->verify($callbackToken, $payment->koperasi)) {
            // Gunakan prefix `rejected:` agar percobaan bertoken palsu tidak mencemari kunci idempotensi event sah
            $rejectedEventId = substr('rejected:'.$parsed['provider_event_id'].':'.Str::lower(Str::random(8)), 0, 150);

            $this->recordEventIfNotExists(
                payment: $payment,
                providerEventId: $rejectedEventId,
                eventType: $parsed['event_type'],
                payload: $payload,
                signatureValid: false,
            );

            $this->audit->record(
                action: 'webhook_invalid_signature',
                modelType: Payment::class,
                modelId: $payment->id,
                oldValues: null,
                newValues: [
                    'provider_event_id' => $parsed['provider_event_id'],
                    'payment_reference' => $payment->payment_reference,
                ],
                koperasiId: (int) $payment->koperasi_id,
                actorType: 'webhook',
            );

            return [
                'http_status' => 401,
                'code' => 'invalid_callback_token',
                'message' => 'Token callback webhook Xendit tidak valid.',
            ];
        }

        // 2. Cek idempotensi cepat hanya pada event yang sudah terverifikasi (`signature_valid = true`)
        if ($this->verifiedEventExists($parsed['provider_event_id'])) {
            return [
                'http_status' => 200,
                'code' => 'duplicate_ignored',
                'message' => 'Event webhook sudah pernah diproses sebelumnya.',
            ];
        }

        // 3. Validasi kesesuaian nominal transaksi (cegah manipulasi nominal)
        if ($parsed['amount'] === null || $parsed['amount'] !== (int) $payment->amount) {
            $this->recordEventIfNotExists(
                payment: $payment,
                providerEventId: $parsed['provider_event_id'],
                eventType: $parsed['event_type'],
                payload: $payload,
                signatureValid: true,
            );

            $this->audit->record(
                action: 'payment_amount_mismatch',
                modelType: Payment::class,
                modelId: $payment->id,
                oldValues: ['expected_amount' => (int) $payment->amount],
                newValues: [
                    'incoming_amount' => $parsed['amount'],
                    'provider_event_id' => $parsed['provider_event_id'],
                ],
                koperasiId: (int) $payment->koperasi_id,
                actorType: 'webhook',
            );

            return [
                'http_status' => 422,
                'code' => 'amount_mismatch',
                'message' => 'Nominal pembayaran Xendit tidak sesuai dengan tagihan.',
            ];
        }

        return DB::transaction(function () use ($payment, $parsed, $payload): array {
            $lockedPayment = Payment::query()
                ->withoutGlobalScope('koperasi')
                ->lockForUpdate()
                ->findOrFail($payment->id);

            // Re-check idempotensi di dalam transaksi untuk mencegah race condition webhook paralel
            if ($this->verifiedEventExists($parsed['provider_event_id'])) {
                return [
                    'http_status' => 200,
                    'code' => 'duplicate_ignored',
                    'message' => 'Event webhook sudah pernah diproses sebelumnya.',
                ];
            }

            $this->recordEventIfNotExists(
                payment: $lockedPayment,
                providerEventId: $parsed['provider_event_id'],
                eventType: $parsed['event_type'],
                payload: $payload,
                signatureValid: true,
            );

            if ($parsed['normalized_status'] === 'settled') {
                return $this->settleLockedPayment($lockedPayment, 'webhook');
            }

            $this->failOrExpireLockedPayment(
                payment: $lockedPayment,
                targetPaymentStatus: $parsed['normalized_status'],
                reason: $parsed['normalized_status'] === 'denied'
                    ? 'Pembayaran QRIS ditolak oleh Xendit.'
                    : 'Batas waktu pembayaran QRIS telah berakhir.',
                actorType: 'webhook',
            );

            return [
                'http_status' => 200,
                'code' => 'processed_'.$parsed['normalized_status'],
                'message' => 'Status pembayaran berhasil diperbarui.',
            ];
        }, attempts: 3);
    }

    /**
     * Menyelesaikan pelunasan pembayaran yang terdeteksi lewat sinkronisasi API Xendit
     * (`PaymentService::syncStatus` atau `simulateSandboxPayment`) secara 100% idempoten
     * dengan mekanisme `provider_event_id` yang sama seperti webhook.
     *
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, code: string, message: string}
     */
    public function settleFromApiSync(Payment $payment, string $providerEventId, array $payload): array
    {
        return DB::transaction(function () use ($payment, $providerEventId, $payload): array {
            $lockedPayment = Payment::query()
                ->withoutGlobalScope('koperasi')
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if ($this->verifiedEventExists($providerEventId)) {
                return [
                    'http_status' => 200,
                    'code' => 'duplicate_ignored',
                    'message' => 'Event pembayaran sudah pernah dicatat.',
                ];
            }

            $this->recordEventIfNotExists(
                payment: $lockedPayment,
                providerEventId: $providerEventId,
                eventType: 'qr.payment.sync',
                payload: $payload,
                signatureValid: true,
            );

            return $this->settleLockedPayment($lockedPayment, 'system');
        }, attempts: 3);
    }

    /**
     * Membatalkan otomatis satu tagihan QRIS pending yang melewati batas waktu 15 menit (Scheduler).
     */
    public function expirePendingPayment(int $paymentId): bool
    {
        return DB::transaction(function () use ($paymentId): bool {
            $locked = Payment::query()
                ->withoutGlobalScope('koperasi')
                ->lockForUpdate()
                ->find($paymentId);

            if (! $locked instanceof Payment || $locked->status !== 'pending' || ! $locked->isExpired()) {
                return false;
            }

            $this->failOrExpireLockedPayment(
                payment: $locked,
                targetPaymentStatus: 'expired',
                reason: 'Pembayaran QRIS kedaluwarsa otomatis setelah 15 menit.',
                actorType: 'system',
            );

            return true;
        }, attempts: 3);
    }

    /**
     * Mengekstrak struktur payload webhook Xendit QR Codes (API 2022-07-31 maupun payload datar).
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     event_type: string,
     *     provider_event_id: string,
     *     provider_payment_id: string,
     *     payment_reference: string,
     *     amount: ?int,
     *     normalized_status: ?string
     * }
     */
    private function parseXenditPayload(array $payload): array
    {
        $eventType = trim((string) ($payload['event'] ?? 'qr.payment'));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $providerEventId = trim((string) ($data['id'] ?? $payload['id'] ?? ''));
        $providerPaymentId = trim((string) ($data['qr_id'] ?? ($payload['qr_code']['id'] ?? '')));
        $paymentReference = trim((string) (
            $data['reference_id']
            ?? $data['external_id']
            ?? ($payload['qr_code']['external_id'] ?? '')
        ));

        $rawAmount = $data['amount'] ?? $payload['amount'] ?? null;
        $amount = is_numeric($rawAmount) ? (int) round((float) $rawAmount) : null;

        $rawStatus = strtoupper(trim((string) ($data['status'] ?? $payload['status'] ?? '')));
        $normalizedStatus = match ($rawStatus) {
            'SUCCEEDED', 'COMPLETED', 'PAID', 'SETTLED' => 'settled',
            'EXPIRED' => 'expired',
            'FAILED', 'DENIED', 'VOIDED' => 'denied',
            default => null,
        };

        return [
            'event_type' => $eventType !== '' ? $eventType : 'qr.payment',
            'provider_event_id' => $providerEventId,
            'provider_payment_id' => $providerPaymentId,
            'payment_reference' => $paymentReference,
            'amount' => $amount,
            'normalized_status' => $normalizedStatus,
        ];
    }

    /**
     * Menentukan jalur pelunasan (Pesanan Online atau Transaksi POS) sesuai constraint XOR.
     *
     * @return array{http_status: int, code: string, message: string}
     */
    private function settleLockedPayment(Payment $payment, string $actorType): array
    {
        if ($payment->status === 'settled') {
            return [
                'http_status' => 200,
                'code' => 'already_settled',
                'message' => 'Pembayaran sudah berstatus lunas sebelumnya.',
            ];
        }

        if ($payment->order_id !== null) {
            return $this->settleOnlineOrder($payment, $actorType);
        }

        if ($payment->sale_id !== null) {
            return $this->settlePosSale($payment, $actorType);
        }

        return [
            'http_status' => 422,
            'code' => 'invalid_payment_target',
            'message' => 'Target transaksi pembayaran tidak valid.',
        ];
    }

    /**
     * Pelunasan Pesanan Online + pengiriman notifikasi Email & Database ke pelanggan.
     *
     * @return array{http_status: int, code: string, message: string}
     */
    private function settleOnlineOrder(Payment $payment, string $actorType): array
    {
        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->with(['customer', 'koperasi:id,name'])
            ->where('koperasi_id', $payment->koperasi_id)
            ->lockForUpdate()
            ->findOrFail($payment->order_id);

        $payment->forceFill([
            'status' => 'settled',
            'paid_at' => now(),
        ])->save();

        if ($order->status === 'pending_payment') {
            $order->forceFill(['status' => 'paid'])->save();

            $this->audit->record(
                action: 'order_payment_settled',
                modelType: Order::class,
                modelId: $order->id,
                oldValues: ['status' => 'pending_payment'],
                newValues: ['status' => 'paid', 'payment_reference' => $payment->payment_reference],
                koperasiId: (int) $payment->koperasi_id,
                actorType: $actorType,
            );

            // Kirim konfirmasi pelunasan pesanan via Email SMTP & notifikasi in-app (Tahap R4)
            $customer = $order->customer;
            if ($customer instanceof Customer) {
                $koperasiName = (string) ($order->koperasi?->name ?? 'Koperasi Militer');
                $customer->notify(new OrderStatusChangedNotification(
                    koperasiId: (int) $payment->koperasi_id,
                    koperasiName: $koperasiName,
                    orderId: (int) $order->id,
                    orderNumber: (string) $order->order_number,
                    status: 'paid',
                    message: "Pembayaran QRIS untuk pesanan {$order->order_number} di {$koperasiName} telah diterima. Pesanan Anda segera diproses.",
                ));
            }

            event(new PaymentSettled($payment));

            return [
                'http_status' => 200,
                'code' => 'settled',
                'message' => 'Pembayaran pesanan online berhasil dikonfirmasi.',
            ];
        }

        // Late settlement pada order yang sudah dibatalkan -> catat untuk SOP Refund Luar Sistem (1x24 jam)
        $this->audit->record(
            action: 'order_late_settlement_requires_refund',
            modelType: Order::class,
            modelId: $order->id,
            oldValues: ['status' => $order->status],
            newValues: ['payment_status' => 'settled', 'payment_reference' => $payment->payment_reference],
            koperasiId: (int) $payment->koperasi_id,
            actorType: $actorType,
        );

        return [
            'http_status' => 200,
            'code' => 'late_settlement_logged',
            'message' => 'Pembayaran diterima pada pesanan yang sudah dibatalkan; dicatat untuk peninjauan refund.',
        ];
    }

    /**
     * Pelunasan Transaksi POS QRIS disertai pemotongan stok atomik (UC-09).
     *
     * @return array{http_status: int, code: string, message: string}
     */
    private function settlePosSale(Payment $payment, string $actorType): array
    {
        $sale = Sale::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $payment->koperasi_id)
            ->lockForUpdate()
            ->findOrFail($payment->sale_id);

        $payment->forceFill([
            'status' => 'settled',
            'paid_at' => now(),
        ])->save();

        if ($sale->status !== 'open') {
            $this->audit->record(
                action: 'pos_qris_late_settlement_requires_refund',
                modelType: Sale::class,
                modelId: $sale->id,
                oldValues: ['status' => $sale->status],
                newValues: ['payment_status' => 'settled', 'payment_reference' => $payment->payment_reference],
                koperasiId: (int) $payment->koperasi_id,
                actorType: $actorType,
            );

            return [
                'http_status' => 200,
                'code' => 'late_settlement_logged',
                'message' => 'Pembayaran POS diterima pada transaksi yang tidak lagi terbuka; dicatat untuk refund manual.',
            ];
        }

        $items = SaleItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $payment->koperasi_id)
            ->where('sale_id', $sale->id)
            ->orderBy('product_id')
            ->get();

        $productIds = $items->pluck('product_id')->unique()->values()->all();
        $products = Product::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $payment->koperasi_id)
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // Verifikasi kecukupan stok seluruh item sebelum melakukan pemotongan (cegah stok negatif)
        $shortages = [];
        foreach ($items as $item) {
            /** @var Product|null $product */
            $product = $products->get($item->product_id);
            if ($product === null || (int) $product->stock < (int) $item->quantity) {
                $shortages[] = [
                    'product_id' => $item->product_id,
                    'needed' => (int) $item->quantity,
                    'available' => $product ? (int) $product->stock : 0,
                ];
            }
        }

        if ($shortages !== []) {
            $sale->forceFill(['status' => 'voided'])->save();

            $this->audit->record(
                action: 'pos_qris_settled_insufficient_stock',
                modelType: Sale::class,
                modelId: $sale->id,
                oldValues: ['status' => 'open'],
                newValues: [
                    'status' => 'voided',
                    'payment_reference' => $payment->payment_reference,
                    'shortages' => $shortages,
                ],
                koperasiId: (int) $payment->koperasi_id,
                actorType: $actorType,
            );

            return [
                'http_status' => 200,
                'code' => 'insufficient_stock_voided',
                'message' => 'Stok tidak mencukupi saat pelunasan; transaksi ditandai voided untuk refund manual.',
            ];
        }

        foreach ($items as $item) {
            /** @var Product $product */
            $product = $products->get($item->product_id);
            $qty = (int) $item->quantity;
            $newStock = (int) $product->stock - $qty;

            $product->forceFill(['stock' => $newStock])->save();

            $mutation = new StockMutation;
            $mutation->forceFill([
                'koperasi_id' => $payment->koperasi_id,
                'product_id' => $product->id,
                'type' => 'out_pos',
                'quantity' => -$qty,
                'reference_type' => 'sale',
                'reference_id' => $sale->id,
                'notes' => "POS QRIS Xendit {$sale->invoice_number}",
                'created_at' => now(),
            ])->save();

            if ($newStock === 0) {
                $this->cartInvalidation->invalidateForProduct($product, 'stok produk habis');
            }

            event(new CatalogChanged((int) $payment->koperasi_id, (int) $product->id));
        }

        $sale->forceFill([
            'status' => 'paid',
            'amount_paid' => (int) $payment->amount,
            'change_amount' => 0,
        ])->save();

        $this->audit->record(
            action: 'pos_qris_settled',
            modelType: Sale::class,
            modelId: $sale->id,
            oldValues: ['status' => 'open'],
            newValues: ['status' => 'paid', 'payment_reference' => $payment->payment_reference],
            koperasiId: (int) $payment->koperasi_id,
            actorType: $actorType,
        );

        event(new PaymentSettled($payment));

        return [
            'http_status' => 200,
            'code' => 'settled',
            'message' => 'Pembayaran POS QRIS berhasil dikonfirmasi dan stok telah dipotong.',
        ];
    }

    /**
     * Menandai tagihan gagal/kedaluwarsa, membatalkan Order/Sale terkait, dan mengembalikan stok online.
     */
    private function failOrExpireLockedPayment(
        Payment $payment,
        string $targetPaymentStatus,
        string $reason,
        string $actorType,
    ): void {
        if (in_array($payment->status, ['settled', 'expired', 'denied'], true)) {
            return;
        }

        $payment->forceFill(['status' => $targetPaymentStatus])->save();

        if ($payment->order_id !== null) {
            $order = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $payment->koperasi_id)
                ->lockForUpdate()
                ->find($payment->order_id);

            if ($order instanceof Order && $order->status === 'pending_payment') {
                $orderItems = OrderItem::query()
                    ->withoutGlobalScope('koperasi')
                    ->where('koperasi_id', $payment->koperasi_id)
                    ->where('order_id', $order->id)
                    ->orderBy('product_id')
                    ->get();

                $productIds = $orderItems->pluck('product_id')->unique()->values()->all();
                $products = Product::withTrashed()
                    ->withoutGlobalScope('koperasi')
                    ->where('koperasi_id', $payment->koperasi_id)
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($orderItems as $item) {
                    /** @var Product|null $product */
                    $product = $products->get($item->product_id);
                    if ($product === null) {
                        continue;
                    }

                    $qty = (int) $item->quantity;
                    $product->forceFill(['stock' => (int) $product->stock + $qty])->save();

                    $mutation = new StockMutation;
                    $mutation->forceFill([
                        'koperasi_id' => $payment->koperasi_id,
                        'product_id' => $product->id,
                        'type' => 'return_online',
                        'quantity' => $qty,
                        'reference_type' => 'order',
                        'reference_id' => $order->id,
                        'notes' => "Pengembalian stok {$order->order_number} ({$targetPaymentStatus})",
                        'created_at' => now(),
                    ])->save();

                    event(new CatalogChanged((int) $payment->koperasi_id, (int) $product->id));
                }

                $order->forceFill([
                    'status' => 'cancelled',
                    'cancellation_reason' => $reason,
                ])->save();

                $this->audit->record(
                    action: 'order_cancelled_payment_'.$targetPaymentStatus,
                    modelType: Order::class,
                    modelId: $order->id,
                    oldValues: ['status' => 'pending_payment'],
                    newValues: ['status' => 'cancelled', 'reason' => $reason],
                    koperasiId: (int) $payment->koperasi_id,
                    actorType: $actorType,
                );
            }

            return;
        }

        if ($payment->sale_id !== null) {
            $sale = Sale::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $payment->koperasi_id)
                ->lockForUpdate()
                ->find($payment->sale_id);

            if ($sale instanceof Sale && $sale->status === 'open') {
                $sale->forceFill(['status' => 'cancelled'])->save();

                $this->audit->record(
                    action: 'pos_sale_cancelled_payment_'.$targetPaymentStatus,
                    modelType: Sale::class,
                    modelId: $sale->id,
                    oldValues: ['status' => 'open'],
                    newValues: ['status' => 'cancelled', 'reason' => $reason],
                    koperasiId: (int) $payment->koperasi_id,
                    actorType: $actorType,
                );
            }
        }
    }

    /**
     * Memeriksa apakah event Xendit terverifikasi sudah pernah dicatat pada `payment_events`.
     */
    private function verifiedEventExists(string $providerEventId): bool
    {
        return PaymentEvent::query()
            ->where('provider_event_id', $providerEventId)
            ->where('signature_valid', true)
            ->exists();
    }

    /**
     * Menyimpan log webhook ke `payment_events` secara idempoten.
     *
     * @param  array<string, mixed>  $payload
     */
    private function recordEventIfNotExists(
        Payment $payment,
        string $providerEventId,
        string $eventType,
        array $payload,
        bool $signatureValid,
    ): void {
        if (PaymentEvent::query()->where('provider_event_id', $providerEventId)->exists()) {
            return;
        }

        $event = new PaymentEvent;
        $event->forceFill([
            'payment_id' => $payment->id,
            'provider_event_id' => $providerEventId,
            'event_type' => $eventType,
            'payload' => $payload,
            'signature_valid' => $signatureValid,
            'created_at' => now(),
        ])->save();
    }
}
