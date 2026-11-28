<?php

namespace App\Modules\Ordering\Services;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\GlobalSetting;
use App\Models\Koperasi;
use App\Models\Product;
use App\Modules\Ordering\Notifications\CartClearedBySwitchNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CartService
{
    /**
     * Menambahkan produk ke keranjang anggota.
     * Jika keranjang berisi produk dari koperasi berbeda, keranjang lama dibersihkan & dikirim notifikasi.
     *
     * @return array{switched: bool, previous_koperasi_name: ?string, item: CartItem}
     */
    public function addItem(Customer $customer, Koperasi $koperasi, int $productId, int $quantity = 1): array
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah produk minimal 1.',
            ]);
        }

        if ($koperasi->status !== 'active') {
            throw ValidationException::withMessages([
                'koperasi' => 'Koperasi sedang tidak aktif menerima pesanan.',
            ]);
        }

        /** @var Product|null $product */ $product = Product::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('is_available', true)
            ->find($productId);

        if (! $product instanceof Product) {
            throw ValidationException::withMessages([
                'product' => 'Produk tidak ditemukan atau sedang tidak tersedia.',
            ]);
        }

        if ((int) $product->stock < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Stok produk sedang habis.',
            ]);
        }

        return DB::transaction(function () use ($customer, $koperasi, $product, $quantity): array {
            $switched = false;
            $previousName = null;

            $existingDifferent = CartItem::query()
                ->where('customer_id', $customer->id)
                ->where('koperasi_id', '!=', $koperasi->id)
                ->with('koperasi:id,name')
                ->first();

            if ($existingDifferent instanceof CartItem) {
                $switched = true;
                $previousKoperasiId = (int) $existingDifferent->koperasi_id;
                $previousName = (string) ($existingDifferent->koperasi?->name ?? 'Koperasi Sebelumnya');

                CartItem::query()
                    ->where('customer_id', $customer->id)
                    ->where('koperasi_id', '!=', $koperasi->id)
                    ->delete();

                $customer->notify(new CartClearedBySwitchNotification(
                    previousKoperasiId: $previousKoperasiId,
                    previousKoperasiName: $previousName,
                    newKoperasiId: (int) $koperasi->id,
                    newKoperasiName: (string) $koperasi->name,
                ));
            }

            $cartItem = CartItem::query()
                ->where('customer_id', $customer->id)
                ->where('koperasi_id', $koperasi->id)
                ->where('product_id', $product->id)
                ->first();

            $newQty = ($cartItem ? (int) $cartItem->quantity : 0) + $quantity;

            if ($newQty > (int) $product->stock) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok {$product->name} tersisa {$product->stock} unit.",
                ]);
            }

            if (! $cartItem instanceof CartItem) {
                $cartItem = new CartItem;
                $cartItem->forceFill([
                    'customer_id' => $customer->id,
                    'koperasi_id' => $koperasi->id,
                    'product_id' => $product->id,
                    'quantity' => $newQty,
                ])->save();
            } else {
                $cartItem->forceFill(['quantity' => $newQty])->save();
            }

            return [
                'switched' => $switched,
                'previous_koperasi_name' => $previousName,
                'item' => $cartItem,
            ];
        });
    }

    public function updateQuantity(Customer $customer, int $cartItemId, int $quantity): void
    {
        $cartItem = CartItem::query()
            ->where('customer_id', $customer->id)
            ->findOrFail($cartItemId);

        if ($quantity <= 0) {
            $cartItem->delete();

            return;
        }

        /** @var Product|null $product */ $product = Product::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $cartItem->koperasi_id)
            ->where('is_available', true)
            ->find($cartItem->product_id);

        if (! $product instanceof Product) {
            $cartItem->delete();
            throw ValidationException::withMessages([
                'product' => 'Produk tidak lagi tersedia dan telah dihapus dari keranjang.',
            ]);
        }

        if ($quantity > (int) $product->stock) {
            throw ValidationException::withMessages([
                'quantity' => "Stok {$product->name} hanya tersisa {$product->stock} unit.",
            ]);
        }

        $cartItem->forceFill(['quantity' => $quantity])->save();
    }

    public function removeItem(Customer $customer, int $cartItemId): void
    {
        CartItem::query()
            ->where('customer_id', $customer->id)
            ->where('id', $cartItemId)
            ->delete();
    }

    public function clear(Customer $customer): void
    {
        CartItem::query()
            ->where('customer_id', $customer->id)
            ->delete();
    }

    public function totalItemCount(Customer $customer): int
    {
        return (int) CartItem::query()
            ->where('customer_id', $customer->id)
            ->sum('quantity');
    }

    /**
     * Mengembalikan ringkasan keranjang aktif milik anggota beserta kalkulasi pajak & biaya transaksi.
     *
     * @return array{
     *     koperasi: ?Koperasi,
     *     items: Collection<int, array{
     *         id: int,
     *         product_id: int,
     *         name: string,
     *         barcode: string,
     *         unit: string,
     *         price: int,
     *         quantity: int,
     *         stock: int,
     *         subtotal: int,
     *         available: bool
     *     }>,
     *     subtotal: int,
     *     tax_rate: float,
     *     total_tax: int,
     *     total_fee: int,
     *     grand_total: int,
     *     has_unavailable_items: bool
     * }
     */
    public function summary(Customer $customer): array
    {
        $rawItems = CartItem::query()
            ->where('customer_id', $customer->id)
            ->with(['koperasi'])
            ->orderBy('id')
            ->get();

        if ($rawItems->isEmpty()) {
            return [
                'koperasi' => null,
                'items' => new Collection,
                'subtotal' => 0,
                'tax_rate' => 0.0,
                'total_tax' => 0,
                'total_fee' => 0,
                'grand_total' => 0,
                'has_unavailable_items' => false,
            ];
        }

        /** @var Koperasi $koperasi */
        $koperasi = $rawItems->first()->koperasi;

        $products = Product::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->whereIn('id', $rawItems->pluck('product_id'))
            ->with('unit:id,name')
            ->get()
            ->keyBy('id');

        $subtotal = 0;
        $hasUnavailable = false;

        $items = $rawItems->map(function (CartItem $row) use ($products, &$subtotal, &$hasUnavailable): array {
            /** @var Product|null $product */
            $product = $products->get($row->product_id);
            $price = $product ? (int) $product->price : 0;
            $stock = $product ? (int) $product->stock : 0;
            $qty = (int) $row->quantity;
            $available = $product instanceof Product && $product->is_available && $stock >= $qty;

            if (! $available) {
                $hasUnavailable = true;
            }

            $lineTotal = $price * $qty;
            $subtotal += $lineTotal;

            return [
                'id' => (int) $row->id,
                'product_id' => (int) $row->product_id,
                'name' => $product ? (string) $product->name : 'Produk Tidak Tersedia',
                'barcode' => $product ? (string) ($product->barcode ?? '-') : '-',
                'unit' => $product ? (string) ($product->unit?->name ?? 'pcs') : 'pcs',
                'price' => $price,
                'quantity' => $qty,
                'stock' => $stock,
                'subtotal' => $lineTotal,
                'available' => $available,
            ];
        });

        $settings = GlobalSetting::query()->first();
        $taxRate = $settings ? (float) $settings->tax_rate : 0.0;
        $feeFlat = $settings ? (int) $settings->transaction_fee_flat : 0;
        $feePercent = $settings ? (float) $settings->transaction_fee_percent : 0.0;

        $totalTax = (int) round($subtotal * ($taxRate / 100));
        $totalFee = $feeFlat + (int) round($subtotal * ($feePercent / 100));

        return [
            'koperasi' => $koperasi,
            'items' => $items,
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'total_tax' => $totalTax,
            'total_fee' => $totalFee,
            'grand_total' => $subtotal + $totalTax + $totalFee,
            'has_unavailable_items' => $hasUnavailable,
        ];
    }
}
