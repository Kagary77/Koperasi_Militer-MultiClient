<?php

namespace App\Modules\Ordering\Services;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\GlobalSetting;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMutation;
use App\Modules\Catalog\Events\CatalogChanged;
use App\Modules\Catalog\Services\CartInvalidationService;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Services\Shared\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CheckoutService
{
    public function __construct(
        private PaymentService $paymentService,
        private CartInvalidationService $cartInvalidation,
        private AuditLogger $audit,
    ) {}

    /**
     * Memproses checkout keranjang anggota secara atomik dengan lockForUpdate(),
     * memotong stok (out_online), mencatat mutasi stok, lalu menginisialisasi QRIS.
     *
     * @throws ValidationException
     * @throws PaymentException
     */
    public function checkout(Customer $customer, ?string $notes = null): Order
    {
        $order = DB::transaction(function () use ($customer, $notes): Order {
            $cartRows = CartItem::query()
                ->where('customer_id', $customer->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($cartRows->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Keranjang belanja masih kosong.',
                ]);
            }

            $koperasiId = (int) $cartRows->first()->koperasi_id;

            /** @var Koperasi $koperasi */
            $koperasi = Koperasi::query()->findOrFail($koperasiId);

            if ($koperasi->status !== 'active') {
                throw ValidationException::withMessages([
                    'koperasi' => 'Koperasi sedang tidak aktif menerima pesanan.',
                ]);
            }

            $productIds = $cartRows->pluck('product_id')->unique()->values()->all();

            /** @var Collection<int, Product> $products */
            $products = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasiId)
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $preparedItems = [];
            $subtotal = 0;

            foreach ($cartRows as $row) {
                /** @var Product|null $product */
                $product = $products->get((int) $row->product_id);
                $qty = (int) $row->quantity;

                if (! $product instanceof Product || ! $product->is_available) {
                    throw ValidationException::withMessages([
                        'cart' => 'Salah satu produk di keranjang sudah tidak tersedia.',
                    ]);
                }

                if ($qty < 1 || (int) $product->stock < $qty) {
                    throw ValidationException::withMessages([
                        'cart' => "Stok {$product->name} tidak mencukupi (tersisa {$product->stock}).",
                    ]);
                }

                $unitPrice = (int) $product->price;
                $lineSubtotal = $unitPrice * $qty;
                $subtotal += $lineSubtotal;

                $preparedItems[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'price_snapshot' => $unitPrice,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $settings = GlobalSetting::query()->first();
            $taxRate = $settings ? (float) $settings->tax_rate : 0.0;
            $feeFlat = $settings ? (int) $settings->transaction_fee_flat : 0;
            $feePercent = $settings ? (float) $settings->transaction_fee_percent : 0.0;

            $totalTax = (int) round($subtotal * ($taxRate / 100));
            $totalFee = $feeFlat + (int) round($subtotal * ($feePercent / 100));
            $totalAmount = $subtotal + $totalTax + $totalFee;

            $order = new Order;
            $order->forceFill([
                'koperasi_id' => $koperasiId,
                'customer_id' => $customer->id,
                'order_number' => 'ORD-'.now()->format('YmdHis').'-'.strtoupper(Str::random(5)),
                'status' => 'pending_payment',
                'tax_rate_snapshot' => $taxRate,
                'total_tax' => $totalTax,
                'total_fee' => $totalFee,
                'total_amount' => $totalAmount,
            ])->save();

            foreach ($preparedItems as $itemData) {
                /** @var Product $product */
                $product = $itemData['product'];
                $qty = (int) $itemData['quantity'];

                $orderItem = new OrderItem;
                $orderItem->forceFill([
                    'koperasi_id' => $koperasiId,
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => (string) $product->name,
                    'price_snapshot' => (int) $itemData['price_snapshot'],
                    'quantity' => $qty,
                    'subtotal' => (int) $itemData['subtotal'],
                ])->save();

                $newStock = (int) $product->stock - $qty;
                $product->forceFill(['stock' => $newStock])->save();

                $mutation = new StockMutation;
                $mutation->forceFill([
                    'koperasi_id' => $koperasiId,
                    'product_id' => $product->id,
                    'type' => 'out_online',
                    'quantity' => -$qty,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'notes' => "Pesanan online {$order->order_number}",
                    'created_at' => now(),
                ])->save();

                if ($newStock === 0) {
                    $this->cartInvalidation->invalidateForProduct($product, 'stok produk habis');
                }

                event(new CatalogChanged($koperasiId, (int) $product->id));
            }

            CartItem::query()
                ->where('customer_id', $customer->id)
                ->delete();

            $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

            $this->audit->record(
                action: 'order_created_pending_payment',
                modelType: Order::class,
                modelId: $order->id,
                oldValues: null,
                newValues: [
                    'order_number' => $order->order_number,
                    'customer_id' => $customer->id,
                    'total_amount' => $totalAmount,
                    'status' => 'pending_payment',
                    'notes' => $cleanNotes,
                ],
                koperasiId: $koperasiId,
                actorType: 'system',
            );

            return $order;
        }, attempts: 3);

        // Inisialisasi QRIS dinamis (panggilan gateway di luar lock transaksi stok).
        $this->paymentService->initiateForOrder($order);

        return $order->fresh(['items', 'koperasi', 'latestPayment']) ?? $order;
    }
}
