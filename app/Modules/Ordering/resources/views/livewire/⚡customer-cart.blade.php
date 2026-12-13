<?php

use App\Models\Customer;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public ?string $feedback = null;

    public function booted(): void
    {
        abort_unless(Auth::guard('customer')->user() instanceof Customer, 403);
    }

    public function increment(int $cartItemId, int $currentQty): void
    {
        $this->updateQty($cartItemId, $currentQty + 1);
    }

    public function decrement(int $cartItemId, int $currentQty): void
    {
        $this->updateQty($cartItemId, $currentQty - 1);
    }

    public function updateQty(int $cartItemId, int $quantity): void
    {
        $this->resetErrorBag();
        $this->feedback = null;

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            app(CartService::class)->updateQuantity($customer, $cartItemId, $quantity);
            $this->feedback = 'Keranjang diperbarui.';
            unset($this->cart);
        } catch (ValidationException $e) {
            $this->addError('cart', collect($e->errors())->flatten()->first() ?? 'Jumlah tidak valid.');
            unset($this->cart);
        }
    }

    public function remove(int $cartItemId): void
    {
        $this->resetErrorBag();
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();
        app(CartService::class)->removeItem($customer, $cartItemId);
        $this->feedback = 'Item dihapus dari keranjang.';
        unset($this->cart);
    }

    public function clearCart(): void
    {
        $this->resetErrorBag();
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();
        app(CartService::class)->clear($customer);
        $this->feedback = 'Keranjang dikosongkan.';
        unset($this->cart);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function cart(): array
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return app(CartService::class)->summary($customer);
    }
};
?>

@php
    $summary = $this->cart;
    $koperasi = $summary['koperasi'];
    $items = $summary['items'];
@endphp

<div class="space-y-6">
    @if ($feedback)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200" role="status">
            {{ $feedback }}
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if (! $koperasi || $items->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm sm:p-10 dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Keranjang belanja masih kosong"
                description="Pilih koperasi tujuan dan tambahkan kebutuhan sembako Anda ke keranjang."
            />
            <div class="mt-6">
                <a
                    href="{{ route('customer.landing') }}"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white transition hover:bg-slate-700 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                >
                    Pilih Koperasi &amp; Belanja
                </a>
            </div>
        </section>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Daftar Item Keranjang --}}
            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-col justify-between gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-center dark:border-slate-800">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Koperasi Tujuan</p>
                        <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 dark:text-white">{{ $koperasi->name }}</h1>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <a
                            href="{{ route('customer.catalog.index', ['koperasi' => $koperasi->slug]) }}"
                            class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                        >
                            + Tambah Produk Lain
                        </a>
                        <button
                            type="button"
                            wire:click="clearCart"
                            wire:loading.attr="disabled"
                            wire:target="clearCart"
                            class="min-h-11 rounded-xl border border-red-300 px-4 text-sm font-semibold text-red-700 transition hover:bg-red-50 disabled:opacity-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950/40"
                        >
                            Kosongkan
                        </button>
                    </div>
                </div>

                <div class="space-y-3.5">
                    @foreach ($items as $item)
                        <article
                            wire:key="cart-item-{{ $item['id'] }}"
                            class="flex flex-col gap-4 rounded-xl border border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800"
                        >
                            <div class="flex items-center gap-4 min-w-[12rem] flex-1">
                                <div class="h-16 w-16 shrink-0 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-800">
                                    @if (! empty($item['image_url']))
                                        <img
                                            src="{{ $item['image_url'] }}"
                                            alt="{{ $item['name'] }}"
                                            class="h-full w-full object-cover"
                                            loading="lazy"
                                        />
                                    @else
                                        <div class="flex h-full w-full items-center justify-center text-sm font-extrabold uppercase text-slate-500 dark:text-slate-400">
                                            {{ \Illuminate\Support\Str::of($item['name'])->substr(0, 2) }}
                                        </div>
                                    @endif
                                </div>

                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-base font-bold text-slate-900 dark:text-white">{{ $item['name'] }}</p>
                                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                        Rp {{ number_format($item['price'], 0, ',', '.') }} / {{ $item['unit'] }} &middot; Stok: {{ $item['stock'] }}
                                    </p>
                                    @if (! $item['available'])
                                        <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400">
                                            Stok tidak mencukupi atau produk nonaktif.
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-4 sm:justify-end">
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        wire:click="decrement({{ $item['id'] }}, {{ $item['quantity'] }})"
                                        wire:loading.attr="disabled"
                                        wire:target="decrement({{ $item['id'] }}, {{ $item['quantity'] }}), increment({{ $item['id'] }}, {{ $item['quantity'] }})"
                                        class="flex min-h-11 min-w-11 items-center justify-center rounded-xl border border-slate-300 text-base font-bold text-slate-800 transition hover:bg-slate-100 disabled:opacity-40 dark:border-slate-700 dark:text-slate-100 dark:hover:bg-slate-800"
                                        aria-label="Kurangi jumlah"
                                    >
                                        &minus;
                                    </button>
                                    <span class="min-w-8 text-center text-sm font-bold text-slate-900 dark:text-white">{{ $item['quantity'] }}</span>
                                    <button
                                        type="button"
                                        wire:click="increment({{ $item['id'] }}, {{ $item['quantity'] }})"
                                        wire:loading.attr="disabled"
                                        wire:target="decrement({{ $item['id'] }}, {{ $item['quantity'] }}), increment({{ $item['id'] }}, {{ $item['quantity'] }})"
                                        @disabled($item['quantity'] >= $item['stock'])
                                        class="flex min-h-11 min-w-11 items-center justify-center rounded-xl border border-slate-300 text-base font-bold text-slate-800 transition hover:bg-slate-100 disabled:opacity-40 dark:border-slate-700 dark:text-slate-100 dark:hover:bg-slate-800"
                                        aria-label="Tambah jumlah"
                                    >
                                        +
                                    </button>
                                </div>

                                <div class="flex items-center gap-3">
                                    <p class="min-w-[7rem] text-right text-base font-extrabold text-slate-900 dark:text-white">
                                        Rp {{ number_format($item['subtotal'], 0, ',', '.') }}
                                    </p>
                                    <button
                                        type="button"
                                        wire:click="remove({{ $item['id'] }})"
                                        wire:loading.attr="disabled"
                                        wire:target="remove({{ $item['id'] }})"
                                        class="min-h-11 rounded-xl px-3 text-sm font-semibold text-red-600 transition hover:bg-red-50 disabled:opacity-50 dark:text-red-400 dark:hover:bg-red-950/40"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            {{-- Ringkasan Pembayaran --}}
            <aside class="h-fit space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Ringkasan Belanja</h2>

                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-600 dark:text-slate-400">Subtotal Produk</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white">Rp {{ number_format($summary['subtotal'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-600 dark:text-slate-400">PPN ({{ rtrim(rtrim(number_format($summary['tax_rate'], 2, '.', ''), '0'), '.') ?: '0' }}%)</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white">Rp {{ number_format($summary['total_tax'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-600 dark:text-slate-400">Biaya Layanan</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white">Rp {{ number_format($summary['total_fee'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between gap-2 border-t border-slate-200 pt-3 text-base font-extrabold text-slate-900 dark:border-slate-800 dark:text-white">
                        <dt>Total Pembayaran</dt>
                        <dd data-test="cart-grand-total">Rp {{ number_format($summary['grand_total'], 0, ',', '.') }}</dd>
                    </div>
                </dl>

                @if ($summary['has_unavailable_items'])
                    <p class="rounded-xl bg-red-100 p-3.5 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300">
                        Sesuaikan item yang stoknya habis/berubah sebelum melanjutkan checkout.
                    </p>
                @elseif (Route::has('customer.checkout.show'))
                    <a
                        href="{{ route('customer.checkout.show') }}"
                        class="flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                    >
                        Lanjut ke Checkout QRIS
                    </a>
                @else
                    <span class="flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-500 dark:border-slate-700">
                        Siap Checkout QRIS (Tahap P3)
                    </span>
                @endif
            </aside>
        </div>
    @endif
</div>