<?php

namespace App\Modules\Catalog\Services;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Product;
use App\Modules\Catalog\Notifications\CartItemRemovedNotification;

/**
 * ============================================================================
 * LAYANAN INVALIDASI KERANJANG BELANJA (Modul Catalog)
 * ============================================================================
 * Fungsi:
 *   Menghapus item keranjang pelanggan secara otomatis apabila produk terkait
 *   ditandai habis (UC-13), dinonaktifkan, atau dihapus, lalu mengirim
 *   pemberitahuan in-app & Email (SMTP) ke seluruh pelanggan terdampak.
 *
 * Korelasi:
 *   - Dipanggil oleh : `App\Modules\Catalog\Services\ProductStockService`
 *                      saat stok berubah ke 0, status ketersediaan dimatikan,
 *                      atau produk dihapus (soft delete).
 *   - Tabel terkait  : `cart_items`, `customers`, `notifications`.
 *   - Notifikasi     : `App\Modules\Catalog\Notifications\CartItemRemovedNotification`.
 * ============================================================================
 */
final class CartInvalidationService
{
    /**
     * Menghapus seluruh baris keranjang untuk produk tertentu dan memberi tahu pelanggan via Email & in-app.
     *
     * @return int Jumlah baris `cart_items` yang dihapus.
     */
    public function invalidateForProduct(Product $product, string $reason): int
    {
        // Muat seluruh item keranjang terdampak beserta relasi pelanggan dalam 1 kueri (bebas N+1)
        $items = CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->with('customer')
            ->where('koperasi_id', $product->koperasi_id)
            ->where('product_id', $product->id)
            ->get();

        if ($items->isEmpty()) {
            return 0;
        }

        $product->loadMissing('koperasi:id,name');
        $koperasiName = (string) ($product->koperasi?->name ?? 'Koperasi Militer');

        // Ambil daftar pelanggan unik sebelum baris keranjang dihapus
        $customers = $items->pluck('customer')
            ->filter(fn ($customer): bool => $customer instanceof Customer)
            ->unique('id');

        CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->whereIn('id', $items->pluck('id')->all())
            ->delete();

        // Kirim notifikasi in-app + Email SMTP melalui CartItemRemovedNotification
        foreach ($customers as $customer) {
            $customer->notify(new CartItemRemovedNotification(
                koperasiId: (int) $product->koperasi_id,
                koperasiName: $koperasiName,
                productId: (int) $product->id,
                productName: (string) $product->name,
                reason: $reason,
            ));
        }

        return $items->count();
    }
}
