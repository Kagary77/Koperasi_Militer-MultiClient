<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Product;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $koperasiSlug = '';

    public string $search = '';

    public string $categoryId = '';

    public ?string $feedback = null;

    public ?string $switchNotice = null;

    public function mount(int $koperasiId, string $koperasiSlug): void
    {
        $this->koperasiId = $koperasiId;
        $this->koperasiSlug = $koperasiSlug;
    }

    public function addToCart(int $productId): void
    {
        $this->resetErrorBag();
        $this->feedback = null;
        $this->switchNotice = null;

        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            session()->put('url.intended', route('customer.catalog.index', ['koperasi' => $this->koperasiSlug]));
            $this->redirectRoute('customer.login');

            return;
        }

        $koperasi = Koperasi::query()->where('status', 'active')->findOrFail($this->koperasiId);

        try {
            $result = app(CartService::class)->addItem($customer, $koperasi, $productId, 1);

            if ($result['switched'] && $result['previous_koperasi_name']) {
                $this->switchNotice = "Keranjang lama di {$result['previous_koperasi_name']} telah diganti dengan {$koperasi->name}.";
            }

            $this->feedback = 'Produk ditambahkan ke keranjang belanja.';
            unset($this->cartCount);
        } catch (ValidationException $e) {
            $this->addError('cart', collect($e->errors())->flatten()->first() ?? 'Gagal menambahkan produk.');
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Category>
     */
    #[Computed]
    public function categories()
    {
        return Category::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $this->koperasiId)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Product>
     */
    #[Computed]
    public function products()
    {
        $search = trim($this->search);

        return Product::query()
            ->withoutGlobalScope('koperasi')
            ->with(['category:id,name', 'unit:id,name'])
            ->where('koperasi_id', $this->koperasiId)
            ->where('is_available', true)
            ->when($this->categoryId !== '', fn ($q) => $q->where('category_id', (int) $this->categoryId))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('barcode', 'like', $like));
            })
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function cartCount(): int
    {
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            return 0;
        }

        return app(CartService::class)->totalItemCount($customer);
    }
};
?>
<div class="space-y-6">
    @if ($switchNotice)
        <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3.5 text-sm font-medium text-amber-900 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200" role="status">
            {{ $switchNotice }}
        </div>
    @endif

    @if ($feedback)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200" role="status">
            <span>{{ $feedback }}</span>
            <a href="{{ route('customer.cart.index') }}" class="font-bold underline underline-offset-4">
                Lihat Keranjang ({{ $this->cartCount }})
            </a>
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="grid flex-1 grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input
                    name="search"
                    label="Cari Produk / Barcode"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Beras, minyak goreng, gula..."
                />

                <div class="flex flex-col gap-1.5">
                    <label for="categoryId" class="text-sm font-medium text-slate-700 dark:text-slate-200">Kategori</label>
                    <select
                        id="categoryId"
                        wire:model.live="categoryId"
                        class="min-h-11 rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 focus:border-slate-500 focus:outline-none dark:border-slate-600 dark:bg-slate-800 dark:text-white"
                    >
                        <option value="">Semua Kategori</option>
                        @foreach ($this->categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @auth('customer')
                <a
                    href="{{ route('customer.cart.index') }}"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2.5 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white transition hover:bg-slate-700 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                >
                    <span>Keranjang</span>
                    <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-xs font-bold dark:bg-slate-900/15" data-test="catalog-cart-count">
                        {{ $this->cartCount }}
                    </span>
                </a>
            @endauth
        </div>
    </section>

    <section class="grid grid-cols-1 gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        @forelse ($this->products as $product)
            @php
                $imageUrl = $product->imageUrl();
            @endphp

            <article
                wire:key="catalog-prod-{{ $product->id }}"
                class="flex flex-col justify-between overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:border-slate-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-700"
            >
                <div>
                    <div class="relative aspect-[4/3] w-full overflow-hidden border-b border-slate-100 bg-slate-100 dark:border-slate-800 dark:bg-slate-800/70">
                        <div class="flex h-full w-full flex-col items-center justify-center gap-1.5 px-4 text-center text-slate-400 dark:text-slate-500">
                            <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="16" rx="2" />
                                <circle cx="9" cy="10" r="1.5" />
                                <path d="m21 15-4.5-4.5L9 18" />
                            </svg>
                            <span class="text-xs font-medium">Belum ada foto produk</span>
                        </div>

                        @if ($imageUrl)
                            <img
                                src="{{ $imageUrl }}"
                                alt="{{ $product->name }}"
                                loading="lazy"
                                onerror="this.remove()"
                                class="absolute inset-0 h-full w-full object-cover"
                            />
                        @endif
                    </div>

                    <div class="p-5 pb-0 sm:p-6 sm:pb-0">
                        <div class="flex items-start justify-between gap-2">
                            <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                {{ $product->category?->name ?? 'Umum' }}
                            </span>
                            @if ($product->barcode)
                                <span class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ $product->barcode }}</span>
                            @endif
                        </div>

                        <h2 class="mt-3 text-base font-bold leading-snug text-slate-900 sm:text-lg dark:text-white">
                            {{ $product->name }}
                        </h2>

                        @if ($product->description)
                            <p class="mt-1.5 line-clamp-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                                {{ $product->description }}
                            </p>
                        @endif
                    </div>
                </div>

                <div class="mt-5 border-t border-slate-100 p-5 pt-4 sm:p-6 sm:pt-4 dark:border-slate-800">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-lg font-extrabold text-slate-900 dark:text-white">
                            Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                            <span class="text-xs font-normal text-slate-500 dark:text-slate-400">/ {{ $product->unit?->name ?? 'pcs' }}</span>
                        </p>
                        <p @class([
                            'text-xs font-semibold',
                            'text-emerald-700 dark:text-emerald-400' => (int) $product->stock > 0,
                            'text-red-600 dark:text-red-400' => (int) $product->stock <= 0,
                        ])>
                            {{ (int) $product->stock > 0 ? "Stok: {$product->stock}" : 'Stok Habis' }}
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="addToCart({{ $product->id }})"
                        wire:loading.attr="disabled"
                        wire:target="addToCart({{ $product->id }})"
                        @disabled((int) $product->stock <= 0)
                        class="mt-4 flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                    >
                        <span wire:loading.remove wire:target="addToCart({{ $product->id }})">
                            {{ (int) $product->stock > 0 ? '+ Tambah ke Keranjang' : 'Stok Habis' }}
                        </span>
                        <span wire:loading wire:target="addToCart({{ $product->id }})">
                            Menambahkan...
                        </span>
                    </button>
                </div>
            </article>
        @empty
            <div class="col-span-full">
                <x-empty-state
                    title="Produk tidak ditemukan"
                    description="Coba kata kunci lain atau pilih semua kategori untuk melihat katalog lengkap."
                />
            </div>
        @endforelse
    </section>
</div>
