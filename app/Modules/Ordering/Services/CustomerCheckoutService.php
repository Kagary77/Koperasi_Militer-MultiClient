<?php

namespace App\Modules\Ordering\Services;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMutation;
use App\Modules\Catalog\Events\CatalogChanged;
use App\Modules\Catalog\Services\CartInvalidationService;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ============================================================================
 * LAYANAN CHECKOUT ATOMIK & PEMBATALAN MANDIRI PELANGGAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   1. Mengonversi keranjang pelanggan pada satu unit koperasi menjadi pesanan
 *      resmi (`orders` + `order_items`) berstatus `pending_payment` secara atomik:
 *      - Mengunci baris produk berurutan (`orderBy('id')->lockForUpdate()`) untuk
 *        mencegah overselling maupun deadlock pada transaksi bersamaan.
 *      - Memotong stok langsung (`type = 'out_online'`) dan mencatat `stock_mutations`.
 *      - Membekukan snapshot tarif PPN & biaya dari `CustomerCartService::calculateTotals()`.
 *      - Mengosongkan keranjang pelanggan lalu menginvalidasi keranjang pelanggan lain
 *        apabila stok produk menyentuh 0.
 *   2. Mengizinkan pelanggan membatalkan sendiri pesanan yang masih berstatus
 *      `pending_payment` dengan pengembalian stok atomik (`return_online`) dan
 *      penandaan tagihan QRIS terkait sebagai `expired`.
 *
 * Korelasi:
 *   - Tabel DB        : `cart_items`, `products`, `orders`, `order_items`,
 *                       `stock_mutations`, `payments`, `audit_logs`.
 *   - Layanan terkait : `CustomerCartService` (kalkulasi PPN/fee),
 *                       `CartInvalidationService` (notifikasi keranjang pelanggan lain),
 *                       `PaymentService::initiateForOrder()` (dipanggil DI LUAR transaksi DB).
 *   - Konsumen UI     : `ordering::checkout-view` & `ordering::customer-order-detail`.
 * ============================================================================
 */
final class CustomerCheckoutService
{
    public function __construct(
        private CustomerCartService $cart,
        private CartInvalidationService $cartInvalidation,
        private AuditLogger $audit,
    ) {}

    /**
     * Memproses checkout keranjang menjadi Order berstatus `pending_payment` secara atomik.
     * Pemanggilan API Xendit dilakukan oleh pemanggil SETELAH transaksi DB ini selesai commit.
     *
     * @throws OrderingException
     */
    public function checkout(Customer $customer, Koperasi $koperasi): Order
    {
        if (! $customer->isActive() || ! $customer->hasVerifiedEmail()) {
            throw OrderingException::unauthorizedAction('Akun pelanggan harus aktif dan surel terverifikasi untuk checkout.');
        }

        if (! $koperasi->isActive()) {
            throw OrderingException::koperasiInactive();
        }

        return DB::transaction(function () use ($customer, $koperasi): Order {
            // 1. Kunci seluruh item keranjang pelanggan pada koperasi ini dengan urutan deterministik
            $cartItems = CartItem::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->where('customer_id', $customer->id)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            if ($cartItems->isEmpty()) {
                throw OrderingException::cartEmpty();
            }

            // 2. Kunci seluruh baris produk terkait secara urut ID untuk mencegah deadlock & overselling
            $productIds = $cartItems->pluck('product_id')->unique()->sort()->values()->all();
            $products = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = 0;
            $preparedLines = [];

            foreach ($cartItems as $cartItem) {
                /** @var Product|null $product */
                $product = $products->get($cartItem->product_id);
                $qty = (int) $cartItem->quantity;

                if (! $product instanceof Product || ! $product->is_available) {
                    throw OrderingException::productNotAvailable($product?->name ?? "#{$cartItem->product_id}");
                }

                if ((int) $product->stock < $qty) {
                    throw OrderingException::insufficientStock((string) $product->name, (int) $product->stock);
                }

                $lineSubtotal = (int) $product->price * $qty;
                $subtotal += $lineSubtotal;

                $preparedLines[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'subtotal' => $lineSubtotal,
                ];
            }

            // 3. Hitung pajak & biaya menggunakan sumber kebenaran tunggal NationalTariffService
            $totals = $this->cart->calculateTotals($subtotal);

            if (! $totals['meets_min_order']) {
                throw OrderingException::minimumOrderNotMet($totals['min_order_amount']);
            }

            // 4. Simpan header pesanan online beserta snapshot tarif nasional
            $order = new Order;
            $order->forceFill([
                'koperasi_id' => $koperasi->id,
                'customer_id' => $customer->id,
                'order_number' => $this->generateOrderNumber((int) $koperasi->id),
                'status' => 'pending_payment',
                'tax_rate_snapshot' => $totals['ppn_rate'],
                'total_tax' => $totals['total_tax'],
                'total_fee' => $totals['total_fee'],
                'total_amount' => $totals['total_amount'],
                'cancellation_reason' => null,
            ])->save();

            // 5. Hapus keranjang pelanggan INI terlebih dahulu sebelum potensi invalidasi keranjang pelanggan lain
            CartItem::query()
                ->withoutGlobalScope('koperasi')
                ->whereIn('id', $cartItems->pluck('id')->all())
                ->delete();

            // 6. Simpan rincian item pesanan, potong stok atomik, & catat buku besar mutasi stok
            foreach ($preparedLines as $line) {
                /** @var Product $product */
                $product = $line['product'];
                $qty = (int) $line['quantity'];

                $orderItem = new OrderItem;
                $orderItem->forceFill([
                    'koperasi_id' => $koperasi->id,
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => (string) $product->name,
                    'price_snapshot' => (int) $product->price,
                    'quantity' => $qty,
                    'subtotal' => (int) $line['subtotal'],
                ])->save();

                $newStock = (int) $product->stock - $qty;
                $product->forceFill(['stock' => $newStock])->save();

                $mutation = new StockMutation;
                $mutation->forceFill([
                    'koperasi_id' => $koperasi->id,
                    'product_id' => $product->id,
                    'type' => 'out_online',
                    'quantity' => -$qty,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'notes' => "Checkout pesanan online {$order->order_number}",
                    'created_at' => now(),
                ])->save();

                // Jika stok habis, bersihkan item dari keranjang pelanggan lain & kirim notifikasi Email
                if ($newStock === 0) {
                    $this->cartInvalidation->invalidateForProduct($product, 'stok produk habis');
                }

                event(new CatalogChanged((int) $koperasi->id, (int) $product->id));
            }

            // 7. Catat audit trail (userId = null karena audit_logs.user_id merujuk ke tabel staf `users`)
            $this->audit->record(
                action: 'order_created_online',
                modelType: Order::class,
                modelId: $order->id,
                oldValues: null,
                newValues: [
                    'order_number' => $order->order_number,
                    'customer_id' => (int) $customer->id,
                    'subtotal' => $totals['subtotal'],
                    'total_tax' => $totals['total_tax'],
                    'total_fee' => $totals['total_fee'],
                    'total_amount' => $totals['total_amount'],
                ],
                koperasiId: (int) $koperasi->id,
                userId: null,
                actorType: 'user',
            );

            return $order;
        }, attempts: 3);
    }

    /**
     * Pembatalan mandiri oleh pelanggan khusus untuk pesanan berstatus `pending_payment`.
     * Mengembalikan seluruh stok produk secara atomik dan menandai tagihan QRIS pending sebagai `expired`.
     *
     * @throws OrderingException
     */
    public function cancelPendingOrder(
        Customer $customer,
        Order $order,
        string $reason = 'Dibatalkan oleh pelanggan sebelum pembayaran.',
    ): Order {
        return DB::transaction(function () use ($customer, $order, $reason): Order {
            $locked = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->findOrFail($order->id);

            if ($locked->status !== 'pending_payment') {
                throw OrderingException::unauthorizedAction(
                    "Pesanan berstatus '{$locked->status}' tidak dapat dibatalkan secara mandiri.",
                );
            }

            // Kembalikan stok seluruh item pesanan secara terurut ID produk
            $items = OrderItem::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $locked->koperasi_id)
                ->where('order_id', $locked->id)
                ->orderBy('product_id')
                ->get();

            $productIds = $items->pluck('product_id')->unique()->sort()->values()->all();
            $products = Product::withTrashed()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $locked->koperasi_id)
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($items as $item) {
                /** @var Product|null $product */
                $product = $products->get($item->product_id);
                if ($product === null) {
                    continue;
                }

                $qty = (int) $item->quantity;
                $product->forceFill(['stock' => (int) $product->stock + $qty])->save();

                $mutation = new StockMutation;
                $mutation->forceFill([
                    'koperasi_id' => $locked->koperasi_id,
                    'product_id' => $product->id,
                    'type' => 'return_online',
                    'quantity' => $qty,
                    'reference_type' => 'order',
                    'reference_id' => $locked->id,
                    'notes' => "Pembatalan mandiri {$locked->order_number}",
                    'created_at' => now(),
                ])->save();

                event(new CatalogChanged((int) $locked->koperasi_id, (int) $product->id));
            }

            // Tandai seluruh tagihan QRIS pending milik pesanan ini sebagai kedaluwarsa
            Payment::query()
                ->withoutGlobalScope('koperasi')
                ->where('order_id', $locked->id)
                ->whereIn('status', ['created', 'pending'])
                ->update(['status' => 'expired']);

            $cleanReason = trim($reason) !== '' ? trim($reason) : 'Dibatalkan oleh pelanggan sebelum pembayaran.';

            $locked->forceFill([
                'status' => 'cancelled',
                'cancellation_reason' => $cleanReason,
            ])->save();

            $this->audit->record(
                action: 'order_cancelled_by_customer',
                modelType: Order::class,
                modelId: $locked->id,
                oldValues: ['status' => 'pending_payment'],
                newValues: [
                    'status' => 'cancelled',
                    'customer_id' => (int) $customer->id,
                    'order_number' => $locked->order_number,
                    'cancellation_reason' => $cleanReason,
                ],
                koperasiId: (int) $locked->koperasi_id,
                userId: null,
                actorType: 'user',
            );

            return $locked;
        }, attempts: 3);
    }

    /**
     * Membangkitkan nomor pesanan online unik per satuan koperasi.
     */
    private function generateOrderNumber(int $koperasiId): string
    {
        return 'ORD-'.$koperasiId.'-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
    }
}
