<?php

namespace App\Modules\Koperasi\Services;

use App\Models\Category;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class GlobalCategoryService
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Membuat kategori global baru secara atomik.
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
            $attributes = [
                'name' => $name,
                'slug' => $slug,
            ];

            if (Schema::hasColumn('categories', 'koperasi_id')) {
                $attributes['koperasi_id'] = null;
            }
            if (Schema::hasColumn('categories', 'is_global')) {
                $attributes['is_global'] = true;
            }
            if (Schema::hasColumn('categories', 'is_active')) {
                $attributes['is_active'] = $isActive;
            } elseif (Schema::hasColumn('categories', 'status')) {
                $attributes['status'] = $isActive ? 'active' : 'inactive';
            }

            $category->forceFill($attributes)->save();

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
                actorType: 'user',
                koperasiId: null,
            );

            return $category;
        });
    }

    /**
     * Memperbarui nama atau status aktif kategori global.
     *
     * @param  array{name: string, is_active: bool}  $data
     */
    public function update(Category $category, array $data, User $actor): Category
    {
        return DB::transaction(function () use ($category, $data, $actor): Category {
            $locked = Category::query()->lockForUpdate()->findOrFail($category->id);

            $oldActive = Schema::hasColumn('categories', 'is_active')
                ? (bool) $locked->is_active
                : (($locked->status ?? 'active') === 'active');

            $oldValues = [
                'name' => $locked->name,
                'is_active' => $oldActive,
            ];

            $newActive = (bool) $data['is_active'];
            $updates = [
                'name' => trim($data['name']),
            ];

            if (Schema::hasColumn('categories', 'is_active')) {
                $updates['is_active'] = $newActive;
            } elseif (Schema::hasColumn('categories', 'status')) {
                $updates['status'] = $newActive ? 'active' : 'inactive';
            }

            $locked->forceFill($updates)->save();

            $this->audit->record(
                action: 'global_category_updated',
                modelType: Category::class,
                modelId: $locked->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $locked->name,
                    'is_active' => $newActive,
                ],
                actorType: 'user',
                koperasiId: null,
            );

            return $locked;
        });
    }

    private function generateUniqueSlug(string $source): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'kategori-global';
        }

        $slug = $base;
        $counter = 2;

        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}