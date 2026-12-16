<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: KERANJANG BELANJA PELANGGAN (`ordering::cart-view`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis pengelolaan keranjang belanja per unit koperasi:
 *   1. Penyesuaian kuantitas, hapus item, & kosongkan keranjang (`CustomerCartService`).
 *   2. Ringkasan tarif nasional transparan (Subtotal, PPN %, Biaya Layanan/Platform,
 *      Minimum Transaksi, & Total QRIS).
 *   3. Navigasi langsung menuju halaman Checkout (`customer.checkout.show`).
 *
 * Korelasi:
 *   - Layanan domain : `CustomerCartService`, `NationalTariffService`.
 *   - Otorisasi      : Guard `customer` terverifikasi (dicek ulang di `booted()`).
 * ============================================================================
 */

use App\Models\Customer;
use App\Models\Koperasi;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\CustomerCartService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $koperasiSlug = '';

    public function mount(int $koperasiId, string $koperasiSlug): void
    {
        $this->koperasiId = $koperasiId;
        $this->koperasiSlug = $koperasiSlug;
    }

    /**
     * Penjaga otorisasi sisi server di setiap siklus permintaan Livewire.
     */
    public function booted(): void
    {
        $customer = Auth::guard('customer')->user();

        abort_unless(
            $customer instanceof Customer && $customer->isActive() && $customer->hasVerifiedEmail(),
            403,
        );
    }

    #[Computed]
    public function koperasi(): Koperasi
    {
        $koperasi = Koperasi::query()->findOrFail($this->koperasiId);
        abort_unless($koperasi->isActive(), 404);

        return $koperasi;
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function summary(): array
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return app(CustomerCartService::class)->summaryForKoperasi($customer, $this->koperasi);
    }

    public function adjustQty(int $cartItemId, int $currentQty, int $delta): void
    {
        $this->resetErrorBag('cart');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            app(CustomerCartService::class)->updateQuantity(
                customer: $customer,
                koperasi: $this->koperasi,
                cartItemId: $cartItemId,
                quantity: $currentQty + $delta,
            );

            unset($this->summary);
        } catch (OrderingException $e) {
            $this->addError('cart', $e->getMessage());
        }
    }

    public function removeItem(int $cartItemId): void
    {
        $this->resetErrorBag('cart');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        app(CustomerCartService::class)->removeItem($customer, $this->koperasi, $cartItemId);
        unset($this->summary);
        session()->flash('status', 'Item dihapus dari keranjang.');
    }

    public function clearCart(): void
    {
        $this->resetErrorBag('cart');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        app(CustomerCartService::class)->clearKoperasiCart($customer, $this->koperasi);
        unset($this->summary);
        session()->flash('status', 'Keranjang dikosongkan.');
    }
};
?>

@php
    $summary = $this->summary;
    $items = $summary['items'];
    $issues = $summary['issues'];
    $totals = $summary['totals'];
    $hasCheckoutRoute = Route::has('customer.checkout.show');
@endphp

<div class="space-y-6">
    {{-- Header Ringkas --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('customer.catalog.show', ['koperasi' => $koperasiSlug]) }}" class="text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400">
                ← Katalog {{ $this->koperasi->name }}
            </a>
            <h1 class="mt-1 text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">Keranjang</h1>
        </div>

        @if ($items->isNotEmpty())
            <x-button
                type="button"
                variant="soft-danger"
                wire:click="clearCart"
                wire:confirm="Kosongkan keranjang di {{ $this->koperasi->name }}?"
                class="min-h-10 text-xs"
            >
                Kosongkan
            </x-button>
        @endif
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if ($items->isEmpty())
        <x-empty-state title="Keranjang kosong" description="Pilih produk di {{ $this->koperasi->name }} terlebih dahulu.">
            <x-slot:action>
                <a
                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasiSlug]) }}"
                    class="inline-flex min-h-10 items-center rounded-xl bg-brand-900 px-5 text-xs font-bold text-white hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                >
                    Lihat Katalog →
                </a>
            </x-slot:action>
        </x-empty-state>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Daftar Item --}}
            <section class="space-y-3 lg:col-span-7">
                @foreach ($items as $item)
                    @php
                        $product = $item->product;
                        $issue = $issues[$item->id] ?? null;
                        $lineSubtotal = $product ? ((int) $product->price * (int) $item->quantity) : 0;
                        $imageUrl = ($product && $product->image_path) ? Storage::disk('public')->url($product->image_path) : null;
                    @endphp

                    <article
                        wire:key="cart-item-{{ $item->id }}"
                        @class([
                            'rounded-2xl border bg-white p-4 shadow-2xs dark:bg-slate-900',
                            'border-red-300 dark:border-red-800' => $issue !== null,
                            'border-slate-200/80 dark:border-slate-800' => $issue === null,
                        ])
                    >
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                            <div class="size-14 shrink-0 overflow-hidden rounded-xl bg-canvas ring-1 ring-slate-200/70 dark:bg-slate-800 dark:ring-slate-700">
                                @if ($imageUrl)
                                    <img src="{{ $imageUrl }}" alt="{{ $product?->name }}" class="h-full w-full object-cover" />
                                @else
                                    <div class="flex h-full w-full items-center justify-center text-[10px] font-bold uppercase text-slate-400">Item</div>
                                @endif
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-bold text-slate-900 dark:text-white">
                                    {{ $product?->name ?? 'Produk tidak tersedia' }}
                                </p>
                                @if ($product)
                                    <p class="mt-0.5 text-xs text-slate-400 tabular-nums">
                                        Rp {{ number_format((int) $product->price, 0, ',', '.') }} / {{ $product->unit?->name ?? 'pcs' }} · Stok {{ (int) $product->stock }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex items-center justify-between gap-3 sm:justify-end">
                                <div class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        wire:click="adjustQty({{ $item->id }}, {{ (int) $item->quantity }}, -1)"
                                        class="size-9 rounded-lg border border-slate-200 bg-white text-sm font-bold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800"
                                        aria-label="Kurangi"
                                    >
                                        −
                                    </button>
                                    <span class="w-8 text-center text-xs font-bold tabular-nums">{{ (int) $item->quantity }}</span>
                                    <button
                                        type="button"
                                        wire:click="adjustQty({{ $item->id }}, {{ (int) $item->quantity }}, 1)"
                                        class="size-9 rounded-lg border border-slate-200 bg-white text-sm font-bold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800"
                                        aria-label="Tambah"
                                    >
                                        +
                                    </button>
                                </div>

                                <div class="min-w-[6rem] text-right">
                                    <p class="text-sm font-extrabold text-slate-900 tabular-nums dark:text-white">
                                        Rp {{ number_format($lineSubtotal, 0, ',', '.') }}
                                    </p>
                                    <button
                                        type="button"
                                        wire:click="removeItem({{ $item->id }})"
                                        class="mt-0.5 text-[11px] font-semibold text-red-600 hover:underline"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if ($issue)
                            <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300">
                                {{ $issue }}
                            </p>
                        @endif
                    </article>
                @endforeach
            </section>

            {{-- Ringkasan Tagihan --}}
            <aside class="lg:col-span-5">
                <div class="sticky top-24 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Ringkasan</h2>
                        <span class="text-xs text-slate-400 tabular-nums">{{ $summary['total_quantity'] }} item</span>
                    </div>

                    <dl class="mt-4 space-y-2.5 border-t border-slate-100 pt-4 text-xs dark:border-slate-800">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Subtotal</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($totals['subtotal'], 0, ',', '.') }}</dd>
                        </div>

                        @if ($totals['ppn_rate'] > 0)
                            <div class="flex justify-between">
                                <dt class="text-slate-500">PPN ({{ rtrim(rtrim(number_format($totals['ppn_rate'], 2, '.', ''), '0'), '.') }}%)</dt>
                                <dd class="font-semibold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($totals['total_tax'], 0, ',', '.') }}</dd>
                            </div>
                        @endif

                        @if ($totals['total_fee'] > 0)
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Biaya Layanan</dt>
                                <dd class="font-semibold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($totals['total_fee'], 0, ',', '.') }}</dd>
                            </div>
                        @endif

                        <div class="flex items-baseline justify-between border-t border-slate-100 pt-3 dark:border-slate-800">
                            <dt class="text-sm font-bold text-slate-900 dark:text-white">Total QRIS</dt>
                            <dd class="text-xl font-extrabold text-brand-900 tabular-nums dark:text-brand-400">
                                Rp {{ number_format($totals['total_amount'], 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    @if (! $totals['meets_min_order'] && $totals['min_order_amount'] > 0)
                        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                            Min. transaksi <strong>Rp {{ number_format($totals['min_order_amount'], 0, ',', '.') }}</strong>
                            (kurang Rp {{ number_format($totals['min_order_amount'] - $totals['subtotal'], 0, ',', '.') }}).
                        </div>
                    @endif

                    @if ($issues !== [])
                        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-3 py-2.5 text-xs font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300">
                            Sesuaikan atau hapus item bermasalah sebelum checkout.
                        </div>
                    @endif

                    <div class="mt-5">
                        @if ($hasCheckoutRoute && $summary['can_checkout'])
                            <a
                                href="{{ route('customer.checkout.show', ['koperasi' => $koperasiSlug]) }}"
                                class="flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-900 px-4 text-sm font-bold text-white shadow-xs transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                            >
                                Checkout →
                            </a>
                        @else
                            <button
                                type="button"
                                disabled
                                class="flex min-h-11 w-full cursor-not-allowed items-center justify-center rounded-xl bg-slate-100 px-4 text-sm font-bold text-slate-400 dark:bg-slate-800 dark:text-slate-600"
                            >
                                Lengkapi Syarat Keranjang
                            </button>
                        @endif
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>