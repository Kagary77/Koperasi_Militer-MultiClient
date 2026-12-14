<?php

namespace App\Modules\Ordering\Services;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Product;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Pusat\Services\NationalTariffService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * LAYANAN KERANJANG BELANJA PELANGGAN (Modul Ordering — UC-04 & UC-05)
 * ============================================================================
 * Fungsi:
 *   Mengelola keranjang belanja pelanggan secara terisolasi per unit koperasi:
 *   1. Menambah item ke keranjang dengan validasi atomik status koperasi,
 *      ketersediaan produk (`is_available`), dan kecukupan stok (`stock`).
 *   2. Mengubah jumlah item, menghapus satu item, atau mengosongkan keranjang.
 *   3. Menyusun ringkasan keranjang lengkap beserta estimasi pajak & biaya
 *      nasional (`NationalTariffService`) serta deteksi item bermasalah
 *      (misal stok berkurang setelah produk dimasukkan ke keranjang).
 *
 * Korelasi:
 *   - Tabel DB       : `cart_items`, `products`, `koperasis`, `global_settings`.
 *   - Layanan terkait: `App\Modules\Pusat\Services\NationalTariffService` (PPN & biaya).
 *   - Konsumen UI    : `catalog::storefront` (tambah cepat) & `ordering::cart-view` (kelola keranjang).
 *   - Integrasi P3   : Metode `calculateTotals()` dipakai langsung oleh `CustomerCheckoutService`
 *                      agar pembulatan Rupiah di keranjang dan tagihan Xendit 100% identik.
 * ============================================================================
 */
final class CustomerCartService
{
    public function __construct(
        private NationalTariffService $tariffs,
    ) {}

    /**
     * Menambahkan produk ke keranjang pelanggan pada koperasi tertentu secara atomik.
     *
     * @throws OrderingException
     */
    public function addItem(Customer $customer, Koperasi $koperasi, int $productId, int $quantity = 1): CartItem
    {
        if ($quantity < 1) {
            throw OrderingException::invalidQuantity();
        }

        if (! $koperasi->isActive()) {
            throw OrderingException::koperasiInactive();
        }

        return DB::transaction(function () use ($customer, $koperasi, $productId, $quantity): CartItem {
            $product = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->lockForUpdate()
                ->find($productId);

            if (! $product instanceof Product || ! $product->is_available) {
                throw OrderingException::productNotAvailable($product?->name ?? "#{$productId}");
            }

            $existing = CartItem::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->where('customer_id', $customer->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $targetQty = ($existing ? (int) $existing->quantity : 0) + $quantity;

            if ((int) $product->stock < $targetQty) {
                throw OrderingException::insufficientStock((string) $product->name, (int) $product->stock);
            }

            $item = $existing ?? new CartItem;
            $item->forceFill([
                'koperasi_id' => $koperasi->id,
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'quantity' => $targetQty,
            ])->save();

            return $item->load('product');
        });
    }

    /**
     * Memperbarui jumlah item di keranjang. Jika `$quantity <= 0`, item otomatis dihapus.
     *
     * @throws OrderingException
     */
    public function updateQuantity(Customer $customer, Koperasi $koperasi, int $cartItemId, int $quantity): ?CartItem
    {
        if (! $koperasi->isActive()) {
            throw OrderingException::koperasiInactive();
        }

        return DB::transaction(function () use ($customer, $koperasi, $cartItemId, $quantity): ?CartItem {
            $item = CartItem::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->findOrFail($cartItemId);

            if ($quantity <= 0) {
                $item->delete();

                return null;
            }

            $product = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->lockForUpdate()
                ->find($item->product_id);

            if (! $product instanceof Product || ! $product->is_available) {
                throw OrderingException::productNotAvailable($product?->name ?? "#{$item->product_id}");
            }

            if ((int) $product->stock < $quantity) {
                throw OrderingException::insufficientStock((string) $product->name, (int) $product->stock);
            }

            $item->forceFill(['quantity' => $quantity])->save();

            return $item->load('product');
        });
    }

    /**
     * Menghapus satu baris item dari keranjang pelanggan.
     */
    public function removeItem(Customer $customer, Koperasi $koperasi, int $cartItemId): void
    {
        CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('customer_id', $customer->id)
            ->where('id', $cartItemId)
            ->delete();
    }

    /**
     * Mengosongkan seluruh isi keranjang pelanggan pada satu unit koperasi.
     */
    public function clearKoperasiCart(Customer $customer, Koperasi $koperasi): void
    {
        CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('customer_id', $customer->id)
            ->delete();
    }

    /**
     * Mengambil peta [product_id => quantity] keranjang aktif pelanggan pada satu koperasi
     * agar kartu produk pada etalase menampilkan jumlah di keranjang tanpa N+1 query.
     *
     * @return array<int, int>
     */
    public function productQuantityMap(Customer $customer, Koperasi $koperasi): array
    {
        return CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('customer_id', $customer->id)
            ->pluck('quantity', 'product_id')
            ->map(fn ($qty): int => (int) $qty)
            ->all();
    }

    /**
     * Menyusun ringkasan keranjang lengkap per koperasi: daftar item, deteksi kendala stok/produk,
     * rincian tarif nasional (PPN, biaya layanan, platform fee), dan kesiapan menuju checkout.
     *
     * @return array{
     *     items: Collection<int, CartItem>,
     *     total_quantity: int,
     *     issues: array<int, string>,
     *     totals: array{
     *         subtotal: int,
     *         ppn_rate: float,
     *         total_tax: int,
     *         service_fee_rate: float,
     *         service_fee_amount: int,
     *         platform_fee_flat: int,
     *         total_fee: int,
     *         total_amount: int,
     *         min_order_amount: int,
     *         meets_min_order: bool
     *     },
     *     can_checkout: bool
     * }
     */
    public function summaryForKoperasi(Customer $customer, Koperasi $koperasi): array
    {
        $items = CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('customer_id', $customer->id)
            ->with([
                'product' => fn ($q) => $q
                    ->withoutGlobalScope('koperasi')
                    ->withTrashed()
                    ->with(['unit:id,name', 'category:id,name']),
            ])
            ->orderBy('id')
            ->get();

        $subtotal = 0;
        $totalQty = 0;
        $issues = [];

        foreach ($items as $item) {
            $product = $item->product;
            $qty = (int) $item->quantity;
            $totalQty += $qty;

            if (! $product instanceof Product || $product->trashed() || ! $product->is_available) {
                $issues[(int) $item->id] = 'Produk tidak lagi tersedia. Silakan hapus dari keranjang.';

                continue;
            }

            if ((int) $product->stock < $qty) {
                $issues[(int) $item->id] = "Stok tersisa hanya {$product->stock} {$product->unit?->name}. Sesuaikan jumlah sebelum checkout.";
            }

            $subtotal += (int) $product->price * $qty;
        }

        $totals = $this->calculateTotals($subtotal);

        return [
            'items' => $items,
            'total_quantity' => $totalQty,
            'issues' => $issues,
            'totals' => $totals,
            'can_checkout' => $koperasi->isActive()
                && $items->isNotEmpty()
                && $issues === []
                && $totals['meets_min_order'],
        ];
    }

    /**
     * Menghitung rincian pajak (PPN), biaya layanan persentase, biaya platform tetap,
     * dan grand total berdasarkan konfigurasi persisten `NationalTariffService`.
     *
     * @return array{
     *     subtotal: int,
     *     ppn_rate: float,
     *     total_tax: int,
     *     service_fee_rate: float,
     *     service_fee_amount: int,
     *     platform_fee_flat: int,
     *     total_fee: int,
     *     total_amount: int,
     *     min_order_amount: int,
     *     meets_min_order: bool
     * }
     */
    public function calculateTotals(int $subtotal): array
    {
        $config = $this->tariffs->current();

        $ppnRate = (float) $config['ppn_rate'];
        $serviceFeeRate = (float) $config['service_fee_rate'];
        $platformFeeFlat = $subtotal > 0 ? (int) $config['platform_fee_flat'] : 0;
        $minOrderAmount = (int) $config['min_order_amount'];

        $totalTax = $subtotal > 0 ? (int) round($subtotal * ($ppnRate / 100)) : 0;
        $serviceFeeAmount = $subtotal > 0 ? (int) round($subtotal * ($serviceFeeRate / 100)) : 0;
        $totalFee = $serviceFeeAmount + $platformFeeFlat;

        return [
            'subtotal' => $subtotal,
            'ppn_rate' => $ppnRate,
            'total_tax' => $totalTax,
            'service_fee_rate' => $serviceFeeRate,
            'service_fee_amount' => $serviceFeeAmount,
            'platform_fee_flat' => $platformFeeFlat,
            'total_fee' => $totalFee,
            'total_amount' => $subtotal + $totalTax + $totalFee,
            'min_order_amount' => $minOrderAmount,
            'meets_min_order' => $subtotal > 0 && $subtotal >= $minOrderAmount,
        ];
    }
}
