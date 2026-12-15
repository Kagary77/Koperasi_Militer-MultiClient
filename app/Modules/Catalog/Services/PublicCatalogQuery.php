<?php

namespace App\Modules\Catalog\Services;

use App\Models\Koperasi;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

/**
 * ============================================================================
 * KUERI KATALOG PUBLIK READ-ONLY (Modul Catalog — UC-03)
 * ============================================================================
 * Fungsi:
 *   Menyediakan daftar produk publik untuk satu unit koperasi aktif pada
 *   Portal Pelanggan tanpa pernah mengekspos kolom sensitif internal seperti
 *   `cost_price` (HPP) maupun data koperasi lain.
 *
 * Keamanan & Performa:
 *   - Memeriksa `$koperasi->isActive()` lebih dulu (koperasi nonaktif mengembalikan
 *     koleksi kosong).
 *   - Bypass global scope `BelongsToKoperasi` dilakukan secara aman karena
 *     `KoperasiContext` tidak dipakai di Portal Pelanggan, lalu diganti filter
 *     eksplisit `where('koperasi_id', $koperasi->id)`.
 *   - Menggunakan `select(...)` ketat dan `with(['category:id,name', 'unit:id,name'])`
 *     agar 100% bebas N+1 query.
 *
 * Korelasi:
 *   - Dikonsumsi oleh : Komponen Livewire `catalog::storefront` (Portal Pelanggan).
 *   - Tabel terkait   : `products`, `categories`, `units`.
 * ============================================================================
 */
final class PublicCatalogQuery
{
    /**
     * Mengambil katalog produk terurut alfabetis untuk satu unit koperasi aktif.
     *
     * @return Collection<int, Product>
     */
    public function forKoperasi(
        Koperasi $koperasi,
        string $search = '',
        ?int $categoryId = null,
    ): Collection {
        if (! $koperasi->isActive()) {
            return new Collection;
        }

        $keyword = trim($search);

        return Product::query()
            ->withoutGlobalScope('koperasi')
            ->select([
                'id',
                'koperasi_id',
                'category_id',
                'unit_id',
                'name',
                'slug',
                'description',
                'price',
                'stock',
                'is_available',
                'image_path',
            ])
            ->where('koperasi_id', $koperasi->id)
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $like = '%'.$keyword.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('description', 'like', $like));
            })
            ->with(['category:id,name', 'unit:id,name'])
            ->orderBy('name')
            ->get();
    }
}
