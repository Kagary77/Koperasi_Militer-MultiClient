<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: ETALASE KATALOG PELANGGAN (`catalog::storefront`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis katalog produk per unit koperasi aktif:
 *   1. Pencarian real-time, filter kategori (global + lokal unit), & toggle stok tersedia.
 *   2. Sinkronisasi ketersediaan & stok melalui `PublicCatalogQuery` (polling 15 dtk).
 *   3. Tambah ke keranjang (`CustomerCartService::addItem`) dengan pengalihan otomatis
 *      ke login / verifikasi surel bagi tamu atau akun belum terverifikasi.
 *   4. Pintasan keranjang aktif menuju `customer.cart.show`.
 *
 * Korelasi:
 *   - Query katalog : `App\Modules\Catalog\Services\PublicCatalogQuery`
 *   - Layanan cart  : `App\Modules\Ordering\Services\CustomerCartService`
 *   - Rute tujuan   : `customer.cart.show` (`/k/{koperasi:slug}/keranjang`)
 * ============================================================================
 */

use App\Models\Category;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Product;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\CustomerCartService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $koperasiSlug = '';

    public string $search = '';

    public string $selectedCategoryId = '';

    public bool $onlyAvailable = false;

    public ?string $feedbackMessage = null;

    public function mount(int $koperasiId, string $koperasiSlug): void
    {
        $this->koperasiId = $koperasiId;
        $this->koperasiSlug = $koperasiSlug;
    }

    /**
     * Memastikan unit koperasi selalu ada dan berstatus aktif pada setiap siklus permintaan.
     */
    #[Computed]
    public function koperasi(): Koperasi
    {
        $koperasi = Koperasi::query()->findOrFail($this->koperasiId);
        abort_unless($koperasi->isActive(), 404);

        return $koperasi;
    }

    /**
     * Kategori global Pusat (`koperasi_id = NULL`) + kategori lokal milik unit koperasi ini.
     *
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()
            ->withoutGlobalScope('koperasi')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('koperasi_id')->orWhere('koperasi_id', $this->koperasiId))
            ->orderBy('name')
            ->get(['id', 'name', 'koperasi_id']);
    }

    /**
     * Daftar produk publik koperasi melalui `PublicCatalogQuery` (bebas N+1).
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        $categoryId = $this->selectedCategoryId !== '' ? (int) $this->selectedCategoryId : null;

        $products = app(PublicCatalogQuery::class)->forKoperasi(
            koperasi: $this->koperasi,
            search: trim($this->search),
            categoryId: $categoryId,
        );

        if ($this->onlyAvailable) {
            return $products->filter(fn (Product $p): bool => (bool) $p->is_available && (int) $p->stock > 0)->values();
        }

        return $products;
    }

    /**
     * Peta [product_id => quantity] isi keranjang pelanggan saat ini pada koperasi ini.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function cartQuantities(): array
    {
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            return [];
        }

        return app(CustomerCartService::class)->productQuantityMap($customer, $this->koperasi);
    }

    #[Computed]
    public function cartItemCount(): int
    {
        return array_sum($this->cartQuantities);
    }

    /**
     * Menambahkan 1 unit produk ke keranjang pelanggan.
     */
    public function addToCart(int $productId): void
    {
        $this->resetErrorBag('cart');
        $this->feedbackMessage = null;

        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            session()->put('url.intended', route('customer.catalog.show', ['koperasi' => $this->koperasiSlug]));
            $this->redirectRoute('customer.login');

            return;
        }

        if (! $customer->hasVerifiedEmail()) {
            session()->flash('warning', 'Verifikasi surel diperlukan sebelum menambahkan produk ke keranjang.');
            $this->redirectRoute('customer.verification.notice');

            return;
        }

        try {
            $item = app(CustomerCartService::class)->addItem(
                customer: $customer,
                koperasi: $this->koperasi,
                productId: $productId,
                quantity: 1,
            );

            unset($this->cartQuantities, $this->cartItemCount, $this->products);
            $this->feedbackMessage = "\"{$item->product?->name}\" masuk keranjang ({$item->quantity}×).";
        } catch (OrderingException $e) {
            $this->addError('cart', $e->getMessage());
        }
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->selectedCategoryId = '';
        $this->onlyAvailable = false;
        unset($this->products);
    }
};
?>

<div class="space-y-6" wire:poll.15s>
    {{-- Header Unit Koperasi & Tombol Keranjang --}}
    <section class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs sm:flex-row sm:items-center sm:p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="min-w-0">
            <a href="{{ route('customer.landing') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400">
                ← Ganti Unit
            </a>
            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">{{ $this->koperasi->name }}</h1>
                <x-status-badge status="active">Buka</x-status-badge>
            </div>
            <p class="mt-1 text-xs text-slate-500">
                {{ $this->koperasi->address }} ·
                <span class="font-mono">{{ substr((string) $this->koperasi->open_time, 0, 5) }}–{{ substr((string) $this->koperasi->close_time, 0, 5) }} WIB</span>
                @if ($this->koperasi->phone) · <span class="font-mono">{{ $this->koperasi->phone }}</span> @endif
            </p>
        </div>

        <a
            href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}"
            class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2.5 rounded-xl bg-brand-900 px-5 text-xs font-bold text-white shadow-xs transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
        >
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z" />
            </svg>
            <span>Keranjang</span>
            @if ($this->cartItemCount > 0)
                <span class="rounded-full bg-brand-400 px-2 py-0.5 text-[11px] font-extrabold text-brand-950 tabular-nums">
                    {{ $this->cartItemCount }}
                </span>
            @endif
        </a>
    </section>

    {{-- Umpan Balik Aksi --}}
    @if ($feedbackMessage)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="flex items-center gap-2">
                <span class="size-2 rounded-full bg-emerald-500"></span>
                {{ $feedbackMessage }}
            </span>
            <a href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}" class="font-bold underline">
                Buka Keranjang →
            </a>
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bilah Pencarian & Filter --}}
    <section class="grid grid-cols-1 gap-3 md:grid-cols-12">
        <div class="relative md:col-span-5">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari produk…"
                class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
            />
        </div>

        <div class="md:col-span-4">
            <select
                wire:model.live="selectedCategoryId"
                class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
            >
                <option value="">Semua Kategori</option>
                @foreach ($this->categories as $category)
                    <option value="{{ $category->id }}">
                        {{ $category->name }}{{ $category->koperasi_id !== null ? ' (Unit)' : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center justify-between gap-2 md:col-span-3">
            <label class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-2xs dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                <input type="checkbox" wire:model.live="onlyAvailable" class="rounded border-slate-300 text-brand-900" />
                <span>Tersedia saja</span>
            </label>

            @if ($search !== '' || $selectedCategoryId !== '' || $onlyAvailable)
                <button type="button" wire:click="resetFilters" class="min-h-11 px-2 text-xs font-semibold text-slate-500 hover:text-slate-800">
                    Reset
                </button>
            @endif
        </div>
    </section>

    {{-- Grid Kartu Produk --}}
    <section>
        @if ($this->products->isEmpty())
            <x-empty-state title="Produk tidak ditemukan" description="Ubah kata kunci atau filter kategori." />
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->products as $product)
                    @php
                        $isSellable = (bool) $product->is_available && (int) $product->stock > 0;
                        $inCartQty = $this->cartQuantities[$product->id] ?? 0;
                        $imageUrl = $product->image_path ? Storage::disk('public')->url($product->image_path) : null;
                    @endphp

                    <article
                        wire:key="storefront-prod-{{ $product->id }}"
                        class="flex flex-col justify-between overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-2xs transition hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-brand-700"
                    >
                        <div>
                            <div class="relative aspect-[4/3] w-full bg-canvas dark:bg-slate-800">
                                @if ($imageUrl)
                                    <img src="{{ $imageUrl }}" alt="{{ $product->name }}" loading="lazy" class="h-full w-full object-cover" />
                                @else
                                    <div class="flex h-full w-full items-center justify-center text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                        {{ $product->category?->name ?? 'SIKOPMAS' }}
                                    </div>
                                @endif

                                <div class="absolute left-3 top-3">
                                    @if ($isSellable)
                                        <span class="rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-bold text-brand-900 shadow-2xs tabular-nums dark:bg-slate-900/90 dark:text-brand-400">
                                            Stok {{ $product->stock }} {{ $product->unit?->name }}
                                        </span>
                                    @else
                                        <span class="rounded-full bg-red-600/95 px-2.5 py-1 text-[11px] font-bold text-white">
                                            Habis
                                        </span>
                                    @endif
                                </div>

                                @if ($inCartQty > 0)
                                    <div class="absolute right-3 top-3">
                                        <span class="rounded-full bg-brand-900 px-2.5 py-1 text-[11px] font-bold text-white tabular-nums dark:bg-brand-500 dark:text-brand-950">
                                            {{ $inCartQty }}×
                                        </span>
                                    </div>
                                @endif
                            </div>

                            <div class="p-4">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                    {{ $product->category?->name ?? 'Umum' }}
                                </p>
                                <h2 class="mt-1 line-clamp-2 text-sm font-bold text-slate-900 dark:text-white">
                                    {{ $product->name }}
                                </h2>
                                @if ($product->description)
                                    <p class="mt-1 line-clamp-2 text-xs text-slate-500 dark:text-slate-400">
                                        {{ $product->description }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-3 border-t border-slate-100 p-4 dark:border-slate-800">
                            <div class="tabular-nums">
                                <p class="text-base font-extrabold text-slate-900 dark:text-white">
                                    Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                                </p>
                                <p class="text-[11px] text-slate-400">/ {{ $product->unit?->name ?? 'pcs' }}</p>
                            </div>

                            <button
                                type="button"
                                wire:click="addToCart({{ $product->id }})"
                                wire:loading.attr="disabled"
                                wire:target="addToCart({{ $product->id }})"
                                @disabled(! $isSellable)
                                @class([
                                    'inline-flex min-h-10 items-center rounded-xl px-4 text-xs font-bold transition',
                                    'bg-brand-900 text-white shadow-2xs hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950' => $isSellable,
                                    'cursor-not-allowed bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-600' => ! $isSellable,
                                ])
                            >
                                {{ $isSellable ? '+ Tambah' : 'Habis' }}
                            </button>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>