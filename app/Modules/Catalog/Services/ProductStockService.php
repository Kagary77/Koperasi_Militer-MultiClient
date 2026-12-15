<?php

namespace App\Modules\Catalog\Services;

use App\Models\Product;
use App\Models\StockMutation;
use App\Models\User;
use App\Modules\Catalog\Events\CatalogChanged;
use App\Services\Shared\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * LAYANAN PENYESUAIAN STOK & KETERSEDIAAN PRODUK (Modul Catalog — UC-12 & UC-13)
 * ============================================================================
 * Fungsi:
 *   Menjaga integritas inventaris koperasi secara atomik melalui pessimistic
 *   locking (`lockForUpdate()`) dan buku besar mutasi stok (`stock_mutations`):
 *   1. `adjustStock()`        : Penyesuaian stok manual (Stok Masuk, Stok Keluar,
 *                               Barang Rusak) dengan larangan stok negatif.
 *   2. `toggleAvailability()` : Sakelar cepat 1-ketukan Tersedia <-> Habis (UC-13)
 *                               yang dapat dilakukan oleh Admin Koperasi maupun Kasir.
 *   3. `softDelete()`         : Penghapusan lunak produk agar riwayat transaksi
 *                               POS & pesanan online historis tetap utuh.
 *
 * Alur Integrasi Lintas Portal:
 *   Setiap kali stok menyentuh 0, produk ditandai Habis, atau produk dihapus:
 *   -> `CartInvalidationService` langsung menghapus item terkait dari keranjang
 *      seluruh pelanggan terdampak dan mengirim notifikasi in-app + Email (SMTP).
 *   -> `CatalogChanged` disiarkan setelah commit transaksi DB.
 *
 * Korelasi:
 *   - Tabel DB : `products`, `stock_mutations`, `cart_items`, `audit_logs`, `notifications`.
 *   - Konsumen : Komponen Livewire `catalog::product-manager`.
 * ============================================================================
 */
final class ProductStockService
{
    /** @var array<string, string> */
    public const ADJUSTMENT_TYPES = [
        'in' => 'Stok Masuk',
        'out' => 'Stok Keluar',
        'damaged' => 'Barang Rusak',
    ];

    public function __construct(
        private AuditLogger $audit,
        private CartInvalidationService $cartInvalidation,
    ) {}

    /**
     * Penyesuaian stok manual (masuk, keluar, barang rusak) dengan row lock (UC-12).
     *
     * @throws DomainException Jika jenis/jumlah tidak valid atau hasil stok negatif.
     */
    public function adjustStock(
        Product $product,
        string $adjustmentType,
        int $quantity,
        ?string $notes = null,
        ?User $actor = null,
    ): Product {
        if (! array_key_exists($adjustmentType, self::ADJUSTMENT_TYPES)) {
            throw new DomainException('Jenis penyesuaian stok tidak valid.');
        }

        if ($quantity < 1) {
            throw new DomainException('Jumlah penyesuaian stok harus lebih dari nol.');
        }

        $delta = $adjustmentType === 'in' ? $quantity : -$quantity;
        $mutationType = $adjustmentType === 'in' ? 'in' : 'adjustment';
        $cleanNotes = trim((string) $notes);

        return DB::transaction(function () use ($product, $adjustmentType, $delta, $mutationType, $cleanNotes, $actor): Product {
            // Kunci baris produk agar penyesuaian manual tidak bertabrakan dengan POS / Checkout online
            $locked = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $product->koperasi_id)
                ->lockForUpdate()
                ->findOrFail($product->id);

            $oldStock = (int) $locked->stock;
            $newStock = $oldStock + $delta;

            // UC-12 alur 5a: stok produk tidak boleh bernilai negatif
            if ($newStock < 0) {
                throw new DomainException("Penyesuaian keluar melebihi stok tersedia ({$oldStock}).");
            }

            $locked->forceFill(['stock' => $newStock])->save();

            // Catat pergerakan stok ke buku besar immutable `stock_mutations`
            $mutation = new StockMutation;
            $mutation->forceFill([
                'koperasi_id' => $locked->koperasi_id,
                'product_id' => $locked->id,
                'type' => $mutationType,
                'quantity' => $delta,
                'reference_type' => 'adjustment',
                'reference_id' => null,
                'notes' => $cleanNotes !== '' ? "[{$adjustmentType}] {$cleanNotes}" : "[{$adjustmentType}]",
                'created_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'stock_adjusted',
                modelType: Product::class,
                modelId: $locked->id,
                oldValues: ['stock' => $oldStock],
                newValues: [
                    'stock' => $newStock,
                    'delta' => $delta,
                    'adjustment_type' => $adjustmentType,
                    'notes' => $cleanNotes,
                ],
                koperasiId: (int) $locked->koperasi_id,
                userId: $actor?->id,
            );

            // UC-12 alur 6a: stok menyentuh 0 -> bersihkan keranjang pelanggan & kirim notifikasi Email
            if ($newStock === 0) {
                $this->cartInvalidation->invalidateForProduct($locked, 'stok produk habis');
            }

            event(new CatalogChanged((int) $locked->koperasi_id, (int) $locked->id));

            return $locked;
        });
    }

    /**
     * Sakelar satu ketukan untuk mengubah ketersediaan produk pada katalog (UC-13).
     * Diizinkan untuk Admin Koperasi maupun Kasir.
     */
    public function toggleAvailability(Product $product, ?User $actor = null): Product
    {
        return DB::transaction(function () use ($product, $actor): Product {
            $locked = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $product->koperasi_id)
                ->lockForUpdate()
                ->findOrFail($product->id);

            $before = (bool) $locked->is_available;
            $after = ! $before;

            $locked->forceFill(['is_available' => $after])->save();

            $this->audit->record(
                action: 'product_availability_toggled',
                modelType: Product::class,
                modelId: $locked->id,
                oldValues: ['is_available' => $before],
                newValues: ['is_available' => $after],
                koperasiId: (int) $locked->koperasi_id,
                userId: $actor?->id,
            );

            // UC-13 alur 4a: produk ditandai Habis -> hapus dari keranjang pelanggan & kirim notifikasi Email
            if (! $after) {
                $this->cartInvalidation->invalidateForProduct($locked, 'produk sedang tidak tersedia');
            }

            event(new CatalogChanged((int) $locked->koperasi_id, (int) $locked->id));

            return $locked;
        });
    }

    /**
     * Penghapusan lunak (soft delete) produk (UC-12 alur 3a) beserta invalidasi keranjang pelanggan.
     */
    public function softDelete(Product $product, ?User $actor = null): void
    {
        DB::transaction(function () use ($product, $actor): void {
            $locked = Product::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $product->koperasi_id)
                ->lockForUpdate()
                ->findOrFail($product->id);

            // Hapus item keranjang terdampak sebelum soft delete agar relasi produk tetap terbaca untuk notifikasi
            $this->cartInvalidation->invalidateForProduct($locked, 'produk dihapus dari katalog');

            $locked->delete();

            $this->audit->record(
                action: 'product_deleted',
                modelType: Product::class,
                modelId: $locked->id,
                oldValues: ['name' => $locked->name, 'stock' => $locked->stock],
                newValues: null,
                koperasiId: (int) $locked->koperasi_id,
                userId: $actor?->id,
            );

            event(new CatalogChanged((int) $locked->koperasi_id, (int) $locked->id));
        });
    }
}
