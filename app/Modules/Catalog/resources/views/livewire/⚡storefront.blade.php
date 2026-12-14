<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: ETALASE KATALOG PELANGGAN (`catalog::storefront`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan katalog produk dari satu unit koperasi aktif dengan fitur:
 *   1. Pencarian produk real-time & penyaringan kategori (global + lokal koperasi).
 *   2. Pembaruan ketersediaan & stok melalui `PublicCatalogQuery` (polling ringan 15 dtk).
 *   3. Aksi tambah langsung ke keranjang (`CustomerCartService::addItem`) dengan
 *      pengalihan otomatis ke login / verifikasi surel bagi tamu atau akun belum terverifikasi.
 *   4. Bilah ringkasan keranjang aktif per koperasi menuju halaman keranjang.
 *
 * Korelasi:
 *   - Query katalog  : `App\Modules\Catalog\Services\PublicCatalogQuery`
 *   - Layanan cart   : `App\Modules\Ordering\Services\CustomerCartService`
 *   - Rute tujuan    : `customer.cart.show` (`/k/{koperasi:slug}/keranjang`)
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
     * Daftar kategori aktif yang relevan: kategori global Pusat (`koperasi_id = NULL`)
     * digabung dengan kategori tambahan milik unit koperasi ini.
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
     * Daftar produk publik koperasi melalui `PublicCatalogQuery` (bebas N+1 & terisolasi per koperasi).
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

    /**
     * Total unit barang di keranjang pelanggan khusus pada koperasi ini.
     */
    #[Computed]
    public function cartItemCount(): int
    {
        return array_sum($this->cartQuantities);
    }

    /**
     * Menambahkan 1 unit produk ke keranjang pelanggan.
     * Tamu otomatis diarahkan ke halaman masuk; akun belum terverifikasi diarahkan ke verifikasi surel.
     */
    public function addToCart(int $productId): void
    {
        $this->resetErrorBag('cart');
        $this->feedbackMessage = null;

        $customer = Auth::guard('customer')->user();

        // 1. Jika belum login guard `customer`, simpan URL etalase sebagai intended lalu arahkan ke login
        if (! $customer instanceof Customer) {
            session()->put('url.intended', route('customer.catalog.show', ['koperasi' => $this->koperasiSlug]));
            $this->redirectRoute('customer.login');

            return;
        }

        // 2. Pastikan akun pelanggan aktif dan surel sudah terverifikasi sebelum berbelanja
        if (! $customer->hasVerifiedEmail()) {
            session()->flash('warning', 'Silakan verifikasi alamat surel Anda terlebih dahulu untuk menambahkan produk ke keranjang.');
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
            $this->feedbackMessage = "\"{$item->product?->name}\" ditambahkan ke keranjang (total di keranjang: {$item->quantity}).";
        } catch (OrderingException $e) {
            $this->addError('cart', $e->getMessage());
        }
    }

    /**
     * Mengatur ulang seluruh filter pencarian & kategori etalase.
     */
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
    {{-- Header Identitas Unit Koperasi & Pintasan Keranjang --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <a href="{{ route('customer.landing') }}" class="text-xs font-semibold text-slate-500 underline hover:text-slate-800 dark:hover:text-slate-200">
                    ← Ganti Unit Koperasi
                </a>
                <h1 class="mt-2 text-2xl font-extrabold text-slate-900 dark:text-white">{{ $this->koperasi->name }}</h1>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $this->koperasi->address }}</p>
                <p class="mt-1 font-mono text-xs text-slate-500">
                    Jam Operasional: {{ substr((string) $this->koperasi->open_time, 0, 5) }}–{{ substr((string) $this->koperasi->close_time, 0, 5) }} WIB
                    @if ($this->koperasi->phone) · Telp: {{ $this->koperasi->phone }} @endif
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <a
                    href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-slate-900 px-5 text-sm font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                >
                    <span>Keranjang Belanja</span>
                    @if ($this->cartItemCount > 0)
                        <span class="rounded-full bg-emerald-500 px-2 py-0.5 text-xs font-extrabold text-white">
                            {{ $this->cartItemCount }}
                        </span>
                    @endif
                </a>
            </div>
        </div>
    </section>

    {{-- Umpan Balik Aksi Keranjang --}}
    @if ($feedbackMessage)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span>{{ $feedbackMessage }}</span>
            <a href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}" class="font-bold underline">
                Lihat Keranjang →
            </a>
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bilah Pencarian & Filter Kategori --}}
    <section class="grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-12 dark:border-slate-800 dark:bg-slate-900">
        <div class="md:col-span-5">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nama produk kebutuhan Anda…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
            />
        </div>

        <div class="md:col-span-4">
            <select
                wire:model.live="selectedCategoryId"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
            >
                <option value="">Semua Kategori Produk</option>
                @foreach ($this->categories as $category)
                    <option value="{{ $category->id }}">
                        {{ $category->name }}{{ $category->koperasi_id !== null ? ' (Khusus Unit)' : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center justify-between gap-2 md:col-span-3">
            <label class="inline-flex min-h-11 items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                <input type="checkbox" wire:model.live="onlyAvailable" class="rounded border-slate-300" />
                <span>Hanya yang tersedia</span>
            </label>

            @if ($search !== '' || $selectedCategoryId !== '' || $onlyAvailable)
                <button type="button" wire:click="resetFilters" class="min-h-11 px-2 text-xs font-semibold text-slate-500 underline">
                    Reset
                </button>
            @endif
        </div>
    </section>

    {{-- Grid Kartu Produk Katalog --}}
    <section>
        @if ($this->products->isEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
                <x-empty-state
                    title="Produk tidak ditemukan"
                    description="Belum ada produk yang cocok dengan filter saat ini pada unit koperasi ini."
                />
            </div>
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
                        class="flex flex-col justify-between overflow-hidden rounded-2xl border border-slate-200 bg-white transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
                    >
                        <div>
                            {{-- Foto Produk WebP atau Placeholder Rapi --}}
                            <div class="relative aspect-[4/3] w-full bg-slate-100 dark:bg-slate-800">
                                @if ($imageUrl)
                                    <img
                                        src="{{ $imageUrl }}"
                                        alt="{{ $product->name }}"
                                        loading="lazy"
                                        class="h-full w-full object-cover"
                                    />
                                @else
                                    <div class="flex h-full w-full items-center justify-center text-xs font-semibold uppercase tracking-wider text-slate-400">
                                        {{ $product->category?->name ?? 'Produk Koperasi' }}
                                    </div>
                                @endif

                                <div class="absolute left-3 top-3">
                                    @if ($isSellable)
                                        <span class="rounded-full bg-emerald-600/95 px-2.5 py-1 text-[11px] font-bold text-white">
                                            Stok: {{ $product->stock }} {{ $product->unit?->name }}
                                        </span>
                                    @else
                                        <span class="rounded-full bg-red-600/95 px-2.5 py-1 text-[11px] font-bold text-white">
                                            Habis / Tidak Tersedia
                                        </span>
                                    @endif
                                </div>

                                @if ($inCartQty > 0)
                                    <div class="absolute right-3 top-3">
                                        <span class="rounded-full bg-slate-900/90 px-2.5 py-1 text-[11px] font-bold text-white">
                                            Di Keranjang: {{ $inCartQty }}
                                        </span>
                                    </div>
                                @endif
                            </div>

                            {{-- Detail Nama, Kategori, Deskripsi, & Harga --}}
                            <div class="p-4">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                    {{ $product->category?->name ?? 'Umum' }}
                                </p>
                                <h2 class="mt-1 line-clamp-2 text-base font-bold text-slate-900 dark:text-white">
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
                            <div>
                                <p class="text-lg font-extrabold text-slate-900 dark:text-white">
                                    Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                                </p>
                                <p class="text-[11px] text-slate-500">per {{ $product->unit?->name ?? 'pcs' }}</p>
                            </div>

                            <button
                                type="button"
                                wire:click="addToCart({{ $product->id }})"
                                wire:loading.attr="disabled"
                                wire:target="addToCart({{ $product->id }})"
                                @disabled(! $isSellable)
                                @class([
                                    'inline-flex min-h-11 items-center rounded-lg px-4 text-xs font-bold transition',
                                    'bg-slate-900 text-white hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200' => $isSellable,
                                    'cursor-not-allowed bg-slate-200 text-slate-400 dark:bg-slate-800 dark:text-slate-600' => ! $isSellable,
                                ])
                            >
                                {{ $isSellable ? '+ Keranjang' : 'Stok Habis' }}
                            </button>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>