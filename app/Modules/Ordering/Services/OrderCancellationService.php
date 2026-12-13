<?php

namespace App\Modules\Ordering\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMutation;
use App\Modules\Catalog\Events\CatalogChanged;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrderCancellationService
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Membatalkan pesanan milik anggota yang masih berstatus `pending_payment`
     * secara atomik, mengembalikan stok (`return_online`), dan mencatat audit log.
     *
     * @throws ValidationException
     */
    public function cancelPendingOrder(Customer $customer, int $orderId, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($customer, $orderId, $reason): Order {
            /** @var Order $order */
            $order = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($order->status !== 'pending_payment') {
                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan dengan status menunggu pembayaran yang dapat dibatalkan.',
                ]);
            }

            $koperasiId = (int) $order->koperasi_id;

            $orderItems = OrderItem::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasiId)
                ->where('order_id', $order->id)
                ->orderBy('product_id')
                ->get();

            $productIds = $orderItems->pluck('product_id')->unique()->values()->all();

            $products = Product::withTrashed()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasiId)
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($orderItems as $item) {
                /** @var Product|null $product */
                $product = $products->get((int) $item->product_id);
                if ($product === null) {
                    continue;
                }

                $qty = (int) $item->quantity;
                $product->forceFill(['stock' => (int) $product->stock + $qty])->save();

                $mutation = new StockMutation;
                $mutation->forceFill([
                    'koperasi_id' => $koperasiId,
                    'product_id' => $product->id,
                    'type' => 'return_online',
                    'quantity' => $qty,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'notes' => "Pembatalan mandiri pesanan {$order->order_number}",
                    'created_at' => now(),
                ])->save();

                event(new CatalogChanged($koperasiId, (int) $product->id));
            }

            Payment::query()
                ->where('order_id', $order->id)
                ->where('status', 'pending')
                ->update(['status' => 'expired']);

            $cleanReason = $reason !== null && trim($reason) !== ''
                ? trim($reason)
                : 'Dibatalkan oleh anggota saat menunggu pembayaran.';

            $order->forceFill([
                'status' => 'cancelled',
                'cancellation_reason' => $cleanReason,
            ])->save();

            $this->audit->record(
                action: 'order_cancelled_by_customer',
                modelType: Order::class,
                modelId: $order->id,
                oldValues: ['status' => 'pending_payment'],
                newValues: [
                    'status' => 'cancelled',
                    'customer_id' => $customer->id,
                    'cancellation_reason' => $cleanReason,
                ],
                koperasiId: $koperasiId,
                actorType: 'system',
            );

            return $order->fresh(['items', 'koperasi', 'latestPayment']) ?? $order;
        }, attempts: 3);
    }
}
