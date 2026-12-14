<?php

namespace App\Modules\Pusat\Services;

use App\Models\Category;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ============================================================================
 * LAYANAN MASTER KATEGORI GLOBAL (Modul Pusat)
 * ============================================================================
 * Fungsi:
 *   Mengelola kategori standar nasional (`categories.koperasi_id = NULL`) yang
 *   dapat digunakan oleh seluruh unit koperasi di dalam katalog produk mereka.
 *
 * Korelasi:
 *   - Tabel DB: `categories` (baris global ditandai `koperasi_id = NULL`), `audit_logs`.
 *   - Model: App\Models\Category (dibaca lintas tenant oleh modul Catalog pada scope Koperasi & Pelanggan).
 *   - Konsumen UI: Komponen Livewire `pusat::global-settings-manager`.
 * ============================================================================
 */
final class GlobalCategoryService
{
    public function __construct(
        private AuditLogger $audit,
    ) {}

    /**
     * Membuat kategori global baru secara atomik dan mencatat audit trail.
     *
     * @param  array{name: string, slug?: ?string, is_active?: bool}  $data
     */
    public function create(array $data, User $actor): Category
    {
        return DB::transaction(function () use ($data, $actor): Category {
            $name = trim($data['name']);
            $slug = $this->generateUniqueSlug($data['slug'] ?? $name);
            $isActive = (bool) ($data['is_active'] ?? true);

            $category = new Category;
            $category->forceFill([
                'koperasi_id' => null, // NULL menandakan kategori standar global milik Pusat
                'name' => $name,
                'slug' => $slug,
                'is_active' => $isActive,
            ])->save();

            $this->audit->record(
                action: 'global_category_created',
                modelType: Category::class,
                modelId: $category->id,
                oldValues: null,
                newValues: [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'is_active' => $isActive,
                ],
                koperasiId: null,
                userId: (int) $actor->id,
                actorType: 'user',
            );

            return $category;
        });
    }

    /**
     * Memperbarui nama atau status aktif kategori global yang sudah ada.
     * Menolak perubahan apabila kategori yang diberikan milik tenant koperasi tertentu.
     *
     * @param  array{name: string, is_active: bool}  $data
     */
    public function update(Category $category, array $data, User $actor): Category
    {
        return DB::transaction(function () use ($category, $data, $actor): Category {
            $locked = Category::query()->lockForUpdate()->findOrFail($category->id);

            // Penjagaan batas wewenang: Pusat hanya mengubah kategori global (koperasi_id = NULL)
            if ($locked->koperasi_id !== null) {
                throw new InvalidArgumentException('Hanya kategori global yang dapat diubah melalui Portal Pusat.');
            }

            $oldValues = [
                'name' => $locked->name,
                'is_active' => (bool) $locked->is_active,
            ];

            $newActive = (bool) $data['is_active'];

            $locked->forceFill([
                'name' => trim($data['name']),
                'is_active' => $newActive,
            ])->save();

            $this->audit->record(
                action: 'global_category_updated',
                modelType: Category::class,
                modelId: $locked->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $locked->name,
                    'is_active' => $newActive,
                ],
                koperasiId: null,
                userId: (int) $actor->id,
                actorType: 'user',
            );

            return $locked;
        });
    }

    /**
     * Menghasilkan slug unik pada ruang lingkup kategori global.
     */
    private function generateUniqueSlug(string $source): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'kategori-global';
        }

        $slug = $base;
        $counter = 2;

        while (Category::query()->whereNull('koperasi_id')->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
