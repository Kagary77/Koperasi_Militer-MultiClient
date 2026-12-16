<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN PRODUK & STOK (`catalog::product-manager`)
 * ============================================================================
 * Fungsi:
 *   Pusat inventaris unit koperasi bergaya minimalis:
 *   1. Form produk & kategori dapat dibuka/tutup (`showProductForm`, `showCategoryForm`)
 *      sehingga daftar produk, stok, dan sakelar UC-13 langsung menjadi fokus utama.
 *   2. CRUD Produk (Admin) dengan kompresi WebP (`ProductPhotoStore`) & mutasi stok awal.
 *   3. Stock Adjustment (Admin) beserta 10 riwayat mutasi terakhir (`stock_mutations`).
 *   4. Sakelar cepat 1-ketukan (Admin & Kasir — UC-13) dengan invalidasi keranjang otomatis.
 *
 * Korelasi:
 *   - Layanan domain : `ProductStockService`, `ProductPhotoStore`, `AuditLogger`.
 *   - Tabel DB       : `categories`, `units`, `products`, `stock_mutations`, `audit_logs`.
 * ============================================================================
 */

use App\Models\Category;
use App\Models\Koperasi;
use App\Models\Product;
use App\Models\StockMutation;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Catalog\Events\CatalogChanged;
use App\Modules\Catalog\Services\ProductPhotoStore;
use App\Modules\Catalog\Services\ProductStockService;
use App\Services\Shared\AuditLogger;
use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public int $koperasiId = 0;

    // Toggle panel form agar antarmuka utama tetap lapang & minimalis
    public bool $showProductForm = false;

    public bool $showCategoryForm = false;

    // Form Kategori Tambahan Koperasi
    public string $newCategoryName = '';

    // Form Tambah / Ubah Produk
    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public ?int $categoryId = null;

    public ?int $unitId = null;

    public string $barcode = '';

    public int $price = 0;

    public int $costPrice = 0;

    public int $stock = 0;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $photo = null;

    // Panel Stock Adjustment
    public ?int $adjustingProductId = null;

    public string $adjustmentType = 'in';

    public int $adjustmentQty = 1;

    public string $adjustmentNotes = '';

    // Pencarian & Filter Katalog
    public string $search = '';

    public ?int $filterCategoryId = null;

    public function mount(int $koperasiId): void
    {
        $this->koperasiId = $koperasiId;
    }

    /**
     * Penjaga otorisasi staf koperasi aktif & pemulihan `KoperasiContext`.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless(
            $user instanceof User
            && $user->isActive()
            && in_array($user->role, ['admin_koperasi', 'kasir'], true)
            && (int) $user->koperasi_id === $this->koperasiId,
            403,
        );

        app(KoperasiContext::class)->set(Koperasi::query()->findOrFail($this->koperasiId));
    }

    #[Computed]
    public function isAdmin(): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->isAdminKoperasi();
    }

    /** @return Collection<int, Category> */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()
            ->availableForKoperasi($this->koperasiId)
            ->orderByRaw('koperasi_id IS NOT NULL')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Unit> */
    #[Computed]
    public function units(): Collection
    {
        return Unit::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Product> */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()
            ->with(['category:id,name,koperasi_id', 'unit:id,name'])
            ->when($this->search !== '', function ($query): void {
                $like = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('barcode', 'like', $like));
            })
            ->when($this->filterCategoryId !== null, fn ($query) => $query->where('category_id', $this->filterCategoryId))
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, StockMutation> */
    #[Computed]
    public function recentMutations(): Collection
    {
        if ($this->adjustingProductId === null) {
            return new Collection;
        }

        return StockMutation::query()
            ->where('product_id', $this->adjustingProductId)
            ->latest('id')
            ->limit(10)
            ->get();
    }

    public function toggleProductForm(): void
    {
        abort_unless($this->isAdmin(), 403);

        if ($this->showProductForm) {
            $this->resetProductForm();
            $this->showProductForm = false;
        } else {
            $this->showCategoryForm = false;
            $this->showProductForm = true;
        }
    }

    public function toggleCategoryForm(): void
    {
        abort_unless($this->isAdmin(), 403);

        $this->showCategoryForm = ! $this->showCategoryForm;
        if ($this->showCategoryForm) {
            $this->showProductForm = false;
        }
        $this->resetValidation();
    }

    public function addCategory(): void
    {
        abort_unless($this->isAdmin(), 403);

        $data = $this->validate([
            'newCategoryName' => ['required', 'string', 'max:100'],
        ], [], [
            'newCategoryName' => 'nama kategori',
        ]);

        $slug = Str::slug($data['newCategoryName']);
        if ($slug === '') {
            $this->addError('newCategoryName', 'Nama kategori harus mengandung huruf atau angka.');

            return;
        }

        $exists = Category::query()
            ->withoutGlobalScope('koperasi')
            ->where('slug', $slug)
            ->where(fn ($q) => $q->whereNull('koperasi_id')->orWhere('koperasi_id', $this->koperasiId))
            ->exists();

        if ($exists) {
            $this->addError('newCategoryName', 'Kategori dengan nama tersebut sudah tersedia.');

            return;
        }

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $category = new Category;
        $category->forceFill([
            'koperasi_id' => $this->koperasiId,
            'name' => trim($data['newCategoryName']),
            'slug' => $slug,
            'is_active' => true,
        ])->save();

        app(AuditLogger::class)->record(
            action: 'category_created',
            modelType: Category::class,
            modelId: $category->id,
            oldValues: null,
            newValues: ['name' => $category->name, 'slug' => $category->slug],
            koperasiId: $this->koperasiId,
            userId: (int) $actor->id,
        );

        $this->newCategoryName = '';
        unset($this->categories);
        session()->flash('status', "Kategori \"{$category->name}\" berhasil dibuat.");
    }

    public function saveProduct(): void
    {
        abort_unless($this->isAdmin(), 403);

        $normalizedBarcode = trim($this->barcode) !== '' ? trim($this->barcode) : null;
        $this->barcode = $normalizedBarcode ?? '';

        $rules = [
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'categoryId' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(function ($query): void {
                    $query->where('is_active', true)
                        ->where(fn ($q) => $q->whereNull('koperasi_id')->orWhere('koperasi_id', $this->koperasiId));
                }),
            ],
            'unitId' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where('is_active', true),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('products', 'barcode')
                    ->where('koperasi_id', $this->koperasiId)
                    ->ignore($this->editingId),
            ],
            'price' => ['required', 'integer', 'min:1'],
            'costPrice' => ['required', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];

        $data = $this->validate($rules, [
            'barcode.unique' => 'Barcode sudah digunakan produk lain di koperasi ini.',
        ], [
            'name' => 'nama produk',
            'description' => 'deskripsi',
            'categoryId' => 'kategori',
            'unitId' => 'satuan',
            'barcode' => 'barcode',
            'price' => 'harga jual',
            'costPrice' => 'harga beli',
            'stock' => 'stok awal',
            'photo' => 'foto produk',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();
        $photoStore = app(ProductPhotoStore::class);
        $newImagePath = $this->photo ? $photoStore->store($this->photo, $this->koperasiId) : null;

        if ($this->editingId === null) {
            $product = DB::transaction(function () use ($data, $normalizedBarcode, $newImagePath, $actor): Product {
                $slug = $this->uniqueSlug($data['name']);

                $product = new Product;
                $product->forceFill([
                    'koperasi_id' => $this->koperasiId,
                    'category_id' => $data['categoryId'],
                    'unit_id' => $data['unitId'],
                    'name' => trim($data['name']),
                    'slug' => $slug,
                    'description' => trim((string) $data['description']) ?: null,
                    'barcode' => $normalizedBarcode,
                    'price' => $data['price'],
                    'cost_price' => $data['costPrice'],
                    'stock' => $data['stock'],
                    'is_available' => true,
                    'image_path' => $newImagePath,
                ])->save();

                if ((int) $data['stock'] > 0) {
                    $mutation = new StockMutation;
                    $mutation->forceFill([
                        'koperasi_id' => $this->koperasiId,
                        'product_id' => $product->id,
                        'type' => 'in',
                        'quantity' => (int) $data['stock'],
                        'reference_type' => 'adjustment',
                        'reference_id' => null,
                        'notes' => 'Stok awal pendaftaran produk',
                        'created_at' => now(),
                    ])->save();
                }

                app(AuditLogger::class)->record(
                    action: 'product_created',
                    modelType: Product::class,
                    modelId: $product->id,
                    oldValues: null,
                    newValues: $product->only(['name', 'price', 'cost_price', 'stock', 'barcode']),
                    koperasiId: $this->koperasiId,
                    userId: (int) $actor->id,
                );

                event(new CatalogChanged($this->koperasiId, (int) $product->id));

                return $product;
            });

            session()->flash('status', "Produk \"{$product->name}\" ditambahkan.");
        } else {
            $oldImageToDelete = null;

            $product = DB::transaction(function () use ($data, $normalizedBarcode, $newImagePath, $actor, &$oldImageToDelete): Product {
                $product = Product::query()->lockForUpdate()->findOrFail($this->editingId);
                $before = $product->only(['name', 'price', 'cost_price', 'category_id', 'unit_id', 'barcode']);

                $imagePath = $product->image_path;
                if ($newImagePath !== null) {
                    $oldImageToDelete = $product->image_path;
                    $imagePath = $newImagePath;
                }

                $product->forceFill([
                    'category_id' => $data['categoryId'],
                    'unit_id' => $data['unitId'],
                    'name' => trim($data['name']),
                    'slug' => $this->uniqueSlug($data['name'], $product->id),
                    'description' => trim((string) $data['description']) ?: null,
                    'barcode' => $normalizedBarcode,
                    'price' => $data['price'],
                    'cost_price' => $data['costPrice'],
                    'image_path' => $imagePath,
                ])->save();

                app(AuditLogger::class)->record(
                    action: 'product_updated',
                    modelType: Product::class,
                    modelId: $product->id,
                    oldValues: $before,
                    newValues: $product->only(['name', 'price', 'cost_price', 'category_id', 'unit_id', 'barcode']),
                    koperasiId: $this->koperasiId,
                    userId: (int) $actor->id,
                );

                event(new CatalogChanged($this->koperasiId, (int) $product->id));

                return $product;
            });

            if ($oldImageToDelete !== null) {
                $photoStore->delete($oldImageToDelete);
            }

            session()->flash('status', "Produk \"{$product->name}\" diperbarui.");
        }

        $this->showProductForm = false;
        $this->resetProductForm();
    }

    public function editProduct(int $productId): void
    {
        abort_unless($this->isAdmin(), 403);

        $product = Product::query()->findOrFail($productId);

        $this->showCategoryForm = false;
        $this->showProductForm = true;
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->categoryId = $product->category_id;
        $this->unitId = $product->unit_id;
        $this->barcode = (string) $product->barcode;
        $this->price = $product->price;
        $this->costPrice = $product->cost_price;
        $this->stock = $product->stock;
        $this->photo = null;
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->showProductForm = false;
        $this->resetProductForm();
    }

    public function startAdjustment(int $productId): void
    {
        abort_unless($this->isAdmin(), 403);

        $product = Product::query()->findOrFail($productId);
        $this->adjustingProductId = $product->id;
        $this->adjustmentType = 'in';
        $this->adjustmentQty = 1;
        $this->adjustmentNotes = '';
        $this->resetErrorBag('adjustment');
        unset($this->recentMutations);
    }

    public function cancelAdjustment(): void
    {
        $this->reset(['adjustingProductId', 'adjustmentType', 'adjustmentQty', 'adjustmentNotes']);
        $this->adjustmentType = 'in';
        $this->adjustmentQty = 1;
        unset($this->recentMutations);
    }

    public function submitAdjustment(): void
    {
        abort_unless($this->isAdmin(), 403);

        $this->validate([
            'adjustingProductId' => ['required', 'integer'],
            'adjustmentType' => ['required', Rule::in(array_keys(ProductStockService::ADJUSTMENT_TYPES))],
            'adjustmentQty' => ['required', 'integer', 'min:1'],
            'adjustmentNotes' => ['required', 'string', 'max:250'],
        ], [], [
            'adjustmentType' => 'jenis penyesuaian',
            'adjustmentQty' => 'jumlah',
            'adjustmentNotes' => 'alasan',
        ]);

        $product = Product::query()->findOrFail((int) $this->adjustingProductId);
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        try {
            app(ProductStockService::class)->adjustStock(
                product: $product,
                adjustmentType: $this->adjustmentType,
                quantity: $this->adjustmentQty,
                notes: $this->adjustmentNotes,
                actor: $actor,
            );
        } catch (\DomainException $e) {
            $this->addError('adjustment', $e->getMessage());

            return;
        }

        $this->cancelAdjustment();
        unset($this->products, $this->recentMutations);
        session()->flash('status', "Stok \"{$product->name}\" diperbarui.");
    }

    /**
     * UC-13: Sakelar cepat ketersediaan 1-ketukan — Admin Koperasi & Kasir.
     */
    public function toggleAvailability(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $updated = app(ProductStockService::class)->toggleAvailability($product, $actor);

        unset($this->products);
        session()->flash(
            'status',
            $updated->is_available
                ? "\"{$updated->name}\" ditandai Tersedia."
                : "\"{$updated->name}\" ditandai Habis.",
        );
    }

    public function deleteProduct(int $productId): void
    {
        abort_unless($this->isAdmin(), 403);

        $product = Product::query()->findOrFail($productId);
        $name = $product->name;
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        app(ProductStockService::class)->softDelete($product, $actor);

        if ($this->editingId === $productId) {
            $this->showProductForm = false;
            $this->resetProductForm();
        }
        if ($this->adjustingProductId === $productId) {
            $this->cancelAdjustment();
        }

        unset($this->products);
        session()->flash('status', "Produk \"{$name}\" dihapus.");
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'produk';
        }

        $slug = $base;

        while (
            Product::withTrashed()
                ->where('koperasi_id', $this->koperasiId)
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    private function resetProductForm(): void
    {
        $this->reset(['editingId', 'name', 'description', 'categoryId', 'unitId', 'barcode', 'price', 'costPrice', 'stock', 'photo']);
        $this->resetValidation();
        unset($this->products);
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-5">
    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    {{-- Bar Pencarian, Filter Kategori, & Aksi Cepat Admin --}}
    <section class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-1 flex-wrap items-center gap-2.5">
            <div class="relative min-w-[14rem] flex-1 sm:max-w-xs">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama atau barcode…"
                    class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
                />
            </div>

            <select
                wire:model.live="filterCategoryId"
                class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
            >
                <option value="">Semua Kategori</option>
                @foreach ($this->categories as $cat)
                    <option value="{{ $cat->id }}" wire:key="fcat-{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>

        @if ($this->isAdmin)
            <div class="flex flex-wrap items-center gap-2">
                <x-button type="button" variant="secondary" wire:click="toggleCategoryForm">
                    {{ $showCategoryForm ? 'Tutup Kategori' : '+ Kategori' }}
                </x-button>
                <x-button type="button" :variant="$showProductForm ? 'secondary' : 'primary'" wire:click="toggleProductForm">
                    {{ $showProductForm ? 'Tutup Form' : '+ Produk' }}
                </x-button>
            </div>
        @endif
    </section>

    @if ($this->isAdmin)
        {{-- Panel Kategori Tambahan Koperasi (Collapsible) --}}
        @if ($showCategoryForm)
            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Kategori Unit Koperasi</h2>
                    <span class="text-xs text-slate-400 tabular-nums">{{ $this->categories->count() }} tersedia</span>
                </div>

                <form wire:submit="addCategory" class="mt-3 flex flex-wrap items-end gap-2">
                    <div class="min-w-[14rem] flex-1">
                        <x-input name="newCategoryName" label="Nama Kategori Baru" wire:model="newCategoryName" placeholder="Perlengkapan Dinas" />
                        @error('newCategoryName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <x-button type="submit">Simpan</x-button>
                </form>

                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($this->categories as $cat)
                        <span class="rounded-full border border-slate-200 bg-canvas px-2.5 py-0.5 text-[11px] font-medium text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            {{ $cat->name }}
                            @if ($cat->koperasi_id !== null)
                                <span class="font-bold text-brand-700 dark:text-brand-400">· Unit</span>
                            @endif
                        </span>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Panel Form Tambah / Ubah Produk (Collapsible) --}}
        @if ($showProductForm || $editingId !== null)
            <section class="rounded-2xl border border-brand-200 bg-white p-6 shadow-xs dark:border-brand-800/60 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingId ? 'Ubah Produk' : 'Produk Baru' }}</h2>
                    <button type="button" wire:click="cancelEdit" class="text-xs font-semibold text-slate-400 hover:text-slate-700">Tutup ✕</button>
                </div>

                <form wire:submit="saveProduct" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <x-input name="name" label="Nama Produk" wire:model="name" required />
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="categoryId" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Kategori</label>
                        <select id="categoryId" wire:model="categoryId" class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                            <option value="">Pilih kategori</option>
                            @foreach ($this->categories as $cat)
                                <option value="{{ $cat->id }}" wire:key="cat-{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                        @error('categoryId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="unitId" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Satuan</label>
                        <select id="unitId" wire:model="unitId" class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                            <option value="">Pilih satuan</option>
                            @foreach ($this->units as $unit)
                                <option value="{{ $unit->id }}" wire:key="unit-{{ $unit->id }}">{{ $unit->name }}</option>
                            @endforeach
                        </select>
                        @error('unitId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="price" label="Harga Jual (Rp)" type="number" min="1" wire:model="price" required />
                        @error('price') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="costPrice" label="HPP / Modal (Rp)" type="number" min="0" wire:model="costPrice" required />
                        @error('costPrice') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="barcode" label="Barcode (Opsional)" wire:model="barcode" placeholder="899…" />
                        @error('barcode') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    @if ($editingId === null)
                        <div>
                            <x-input name="stock" label="Stok Awal" type="number" min="0" wire:model="stock" required />
                            @error('stock') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div class="sm:col-span-2">
                        <x-input name="description" label="Deskripsi (Opsional)" wire:model="description" />
                        @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-1.5 sm:col-span-2 lg:col-span-3">
                        <label for="photo" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Foto Produk (WebP maks. 2 MB)</label>
                        <input id="photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="rounded-xl border border-slate-200 bg-canvas p-2 text-xs text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300" />
                        @error('photo') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2 sm:col-span-2 lg:col-span-3">
                        <x-button type="button" variant="secondary" wire:click="cancelEdit">Batal</x-button>
                        <x-button type="submit">{{ $editingId ? 'Simpan Perubahan' : 'Simpan Produk' }}</x-button>
                    </div>
                </form>
            </section>
        @endif

        {{-- Panel Penyesuaian Stok + Riwayat Mutasi --}}
        @if ($adjustingProductId !== null)
            @php($targetProduct = $this->products->firstWhere('id', $adjustingProductId))
            <section class="rounded-2xl border-2 border-brand-900 bg-white p-5 shadow-xs dark:border-brand-500 dark:bg-slate-900" data-test="stock-adjustment-panel">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                        Penyesuaian Stok — {{ $targetProduct?->name }}
                        <span class="ms-1 font-mono text-xs font-normal text-slate-500">(Sisa {{ $targetProduct?->stock }} {{ $targetProduct?->unit?->name }})</span>
                    </h2>
                    <button type="button" wire:click="cancelAdjustment" class="text-xs font-semibold text-slate-400 hover:text-slate-700">Tutup ✕</button>
                </div>

                @error('adjustment')
                    <p class="mt-2 rounded-xl bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ $message }}</p>
                @enderror

                <form wire:submit="submitAdjustment" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="adjustmentType" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Jenis</label>
                        <select id="adjustmentType" wire:model="adjustmentType" class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                            @foreach (\App\Modules\Catalog\Services\ProductStockService::ADJUSTMENT_TYPES as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <x-input name="adjustmentQty" label="Jumlah" type="number" min="1" wire:model="adjustmentQty" required />
                        @error('adjustmentQty') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="adjustmentNotes" label="Alasan" wire:model="adjustmentNotes" placeholder="Restock / barang rusak" required />
                        @error('adjustmentNotes') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2 sm:col-span-3">
                        <x-button type="button" variant="secondary" wire:click="cancelAdjustment">Batal</x-button>
                        <x-button type="submit">Simpan Stok</x-button>
                    </div>
                </form>

                @if ($this->recentMutations->isNotEmpty())
                    <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Riwayat Mutasi Terakhir</p>
                        <div class="mt-2 overflow-x-auto">
                            <table class="w-full min-w-[32rem] text-left text-xs">
                                <thead class="border-b border-slate-100 text-[11px] uppercase text-slate-400 dark:border-slate-800">
                                    <tr>
                                        <th class="py-1.5 pe-3 font-semibold">WIB</th>
                                        <th class="py-1.5 pe-3 font-semibold">Tipe</th>
                                        <th class="py-1.5 pe-3 text-right font-semibold">Delta</th>
                                        <th class="py-1.5 font-semibold">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                                    @foreach ($this->recentMutations as $mut)
                                        <tr wire:key="mut-{{ $mut->id }}">
                                            <td class="py-1.5 pe-3 font-mono text-slate-400 tabular-nums">
                                                {{ optional($mut->created_at)?->setTimezone($tz)->format('d/m H:i') }}
                                            </td>
                                            <td class="py-1.5 pe-3 font-mono font-semibold uppercase text-slate-700 dark:text-slate-300">{{ $mut->type }}</td>
                                            <td class="py-1.5 pe-3 text-right font-mono font-bold tabular-nums {{ (int) $mut->quantity >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                                                {{ (int) $mut->quantity >= 0 ? '+' : '' }}{{ (int) $mut->quantity }}
                                            </td>
                                            <td class="py-1.5 text-slate-500">{{ $mut->notes ?: '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </section>
        @endif
    @endif

    {{-- Tabel Katalog Produk & Sakelar Cepat --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Produk</h2>
            <span class="text-xs text-slate-400 tabular-nums">{{ $this->products->count() }} item</span>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[52rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">Produk</th>
                        <th class="pb-2.5 pe-3 font-semibold">Kategori</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Harga</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Stok</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        @if ($this->isAdmin)
                            <th class="pb-2.5 text-right font-semibold">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($this->products as $product)
                        <tr wire:key="prod-{{ $product->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pe-3">
                                <div class="flex items-center gap-3">
                                    @if ($product->imageUrl())
                                        <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="size-10 shrink-0 rounded-lg object-cover ring-1 ring-slate-200/80">
                                    @else
                                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-[11px] font-bold text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">
                                            {{ Str::upper(Str::substr($product->name, 0, 2)) }}
                                        </span>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $product->name }}</p>
                                        @if ($product->barcode)
                                            <p class="font-mono text-[11px] text-slate-400">{{ $product->barcode }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 pe-3 text-slate-600 dark:text-slate-300">{{ $product->category?->name }}</td>
                            <td class="py-3 pe-3 text-right tabular-nums">
                                <p class="font-bold text-slate-900 dark:text-white">
                                    Rp {{ number_format($product->price, 0, ',', '.') }}
                                    <span class="font-normal text-slate-400">/{{ $product->unit?->name }}</span>
                                </p>
                                @if ($this->isAdmin)
                                    <p class="text-[10px] text-slate-400">HPP Rp {{ number_format((int) $product->cost_price, 0, ',', '.') }}</p>
                                @endif
                            </td>
                            <td class="py-3 pe-3 text-right font-mono text-sm font-extrabold tabular-nums {{ $product->stock === 0 ? 'text-red-600' : ($product->stock <= 5 ? 'text-amber-600' : 'text-slate-900 dark:text-white') }}">
                                {{ $product->stock }}
                            </td>
                            <td class="py-3 pe-3">
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $product->is_available ? 'true' : 'false' }}"
                                    wire:click="toggleAvailability({{ $product->id }})"
                                    class="inline-flex min-h-9 items-center gap-2"
                                    aria-label="Ketersediaan {{ $product->name }}"
                                >
                                    <span @class([
                                        'relative inline-block h-5 w-9 rounded-full transition',
                                        'bg-emerald-500' => $product->is_available,
                                        'bg-slate-300 dark:bg-slate-700' => ! $product->is_available,
                                    ])>
                                        <span @class([
                                            'absolute top-0.5 size-4 rounded-full bg-white shadow-2xs transition',
                                            'left-4' => $product->is_available,
                                            'left-0.5' => ! $product->is_available,
                                        ])></span>
                                    </span>
                                    <span class="text-xs font-semibold {{ $product->is_available ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-400' }}">
                                        {{ $product->is_available ? 'Tersedia' : 'Habis' }}
                                    </span>
                                </button>
                            </td>
                            @if ($this->isAdmin)
                                <td class="py-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            wire:click="startAdjustment({{ $product->id }})"
                                            class="min-h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                        >
                                            Stok
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="editProduct({{ $product->id }})"
                                            class="min-h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                        >
                                            Ubah
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="deleteProduct({{ $product->id }})"
                                            wire:confirm="Hapus produk {{ $product->name }}?"
                                            class="min-h-9 rounded-lg border border-red-200 bg-red-50/70 px-2.5 text-xs font-semibold text-red-700 hover:bg-red-100 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-400"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $this->isAdmin ? 6 : 5 }}" class="py-6">
                                <x-empty-state title="Belum ada produk" description="Klik + Produk untuk mulai mengisi katalog." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>