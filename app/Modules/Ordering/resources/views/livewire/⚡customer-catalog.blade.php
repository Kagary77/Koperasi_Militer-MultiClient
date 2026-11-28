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

<div class="space-y-5">
    {{-- Notifikasi Umpan Balik --}}
    @if ($switchNotice)
        <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200" role="status">
            {{ $switchNotice }}
        </div>
    @endif

    @if ($feedback)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200" role="status">
            <span>{{ $feedback }}</span>
            <a href="{{ route('customer.cart.index') }}" class="font-bold underline">Lihat Keranjang ({{ $this->cartCount }})</a>
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bar Pencarian, Filter Kategori, & Pintasan Keranjang --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input
                    name="search"
                    label="Cari Produk / Barcode"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Beras, minyak goreng, gula…"
                />

                <div class="flex flex-col gap-1">
                    <label for="categoryId" class="text-sm font-medium text-slate-700 dark:text-slate-200">Kategori</label>
                    <select
                        id="categoryId"
                        wire:model.live="categoryId"
                        class="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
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
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                >
                    <span>Keranjang</span>
                    <span class="rounded-full bg-white/20 px-2 py-0.5 text-xs font-bold dark:bg-slate-900/15" data-test="catalog-cart-count">
                        {{ $this->cartCount }}
                    </span>
                </a>
            @endauth
        </div>
    </section>

    {{-- Grid Produk Koperasi --}}
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($this->products as $product)
            <article
                wire:key="catalog-prod-{{ $product->id }}"
                class="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
            >
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            {{ $product->category?->name ?? 'Umum' }}
                        </span>
                        @if ($product->barcode)
                            <span class="font-mono text-xs text-slate-400">{{ $product->barcode }}</span>
                        @endif
                    </div>

                    <h2 class="mt-2 text-base font-bold text-slate-900 dark:text-white">{{ $product->name }}</h2>

                    @if ($product->description)
                        <p class="mt-1 line-clamp-2 text-xs text-slate-500">{{ $product->description }}</p>
                    @endif
                </div>

                <div class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-lg font-extrabold text-slate-900 dark:text-white">
                            Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                            <span class="text-xs font-normal text-slate-500">/ {{ $product->unit?->name ?? 'pcs' }}</span>
                        </p>
                        <p @class([
                            'text-xs font-semibold',
                            'text-emerald-700 dark:text-emerald-400' => (int) $product->stock > 0,
                            'text-red-600' => (int) $product->stock <= 0,
                        ])>
                            {{ (int) $product->stock > 0 ? "Stok: {$product->stock}" : 'Stok Habis' }}
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="addToCart({{ $product->id }})"
                        wire:loading.attr="disabled"
                        @disabled((int) $product->stock <= 0)
                        class="mt-3 flex min-h-11 w-full items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                    >
                        {{ (int) $product->stock > 0 ? '+ Tambah ke Keranjang' : 'Stok Habis' }}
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