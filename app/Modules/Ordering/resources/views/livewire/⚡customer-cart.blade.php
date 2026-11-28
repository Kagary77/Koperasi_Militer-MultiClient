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

<div class="space-y-5">
    @if ($feedback)
        <div class="rounded-xl bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            {{ $feedback }}
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if (! $koperasi || $items->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Keranjang belanja masih kosong"
                description="Pilih koperasi tujuan dan tambahkan kebutuhan sembako Anda ke keranjang."
            />
            <div class="mt-5">
                <a
                    href="{{ route('customer.landing') }}"
                    class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                >
                    Pilih Koperasi &amp; Belanja
                </a>
            </div>
        </section>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Daftar Item Keranjang --}}
            <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Koperasi Tujuan</p>
                        <h1 class="text-lg font-bold">{{ $koperasi->name }}</h1>
                    </div>

                    <div class="flex gap-2">
                        <a
                            href="{{ route('customer.catalog.index', ['koperasi' => $koperasi->slug]) }}"
                            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                        >
                            + Tambah Produk Lain
                        </a>
                        <button
                            type="button"
                            wire:click="clearCart"
                            class="min-h-11 rounded-lg border border-red-300 px-3 text-xs font-semibold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300"
                        >
                            Kosongkan
                        </button>
                    </div>
                </div>

                @foreach ($items as $item)
                    <article
                        wire:key="cart-item-{{ $item['id'] }}"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800"
                    >
                        <div class="min-w-[12rem] flex-1">
                            <p class="font-bold">{{ $item['name'] }}</p>
                            <p class="text-xs text-slate-500">
                                Rp {{ number_format($item['price'], 0, ',', '.') }} / {{ $item['unit'] }} · Stok: {{ $item['stock'] }}
                            </p>
                            @if (! $item['available'])
                                <p class="mt-1 text-xs font-semibold text-red-600">Stok tidak mencukupi atau produk nonaktif.</p>
                            @endif
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                wire:click="decrement({{ $item['id'] }}, {{ $item['quantity'] }})"
                                class="flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-300 font-bold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                aria-label="Kurangi jumlah"
                            >
                                −
                            </button>
                            <span class="min-w-8 text-center text-sm font-bold">{{ $item['quantity'] }}</span>
                            <button
                                type="button"
                                wire:click="increment({{ $item['id'] }}, {{ $item['quantity'] }})"
                                @disabled($item['quantity'] >= $item['stock'])
                                class="flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-300 font-bold hover:bg-slate-100 disabled:opacity-40 dark:border-slate-700 dark:hover:bg-slate-800"
                                aria-label="Tambah jumlah"
                            >
                                +
                            </button>
                        </div>

                        <div class="flex items-center gap-3">
                            <p class="min-w-[6.5rem] text-right font-extrabold">
                                Rp {{ number_format($item['subtotal'], 0, ',', '.') }}
                            </p>
                            <button
                                type="button"
                                wire:click="remove({{ $item['id'] }})"
                                class="min-h-11 rounded-lg px-2.5 text-xs font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"
                            >
                                Hapus
                            </button>
                        </div>
                    </article>
                @endforeach
            </section>

            {{-- Ringkasan Pembayaran --}}
            <aside class="h-fit space-y-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-base font-bold">Ringkasan Belanja</h2>

                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal Produk</dt>
                        <dd class="font-semibold">Rp {{ number_format($summary['subtotal'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">PPN ({{ rtrim(rtrim(number_format($summary['tax_rate'], 2, '.', ''), '0'), '.') ?: '0' }}%)</dt>
                        <dd class="font-semibold">Rp {{ number_format($summary['total_tax'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Biaya Layanan</dt>
                        <dd class="font-semibold">Rp {{ number_format($summary['total_fee'], 0, ',', '.') }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-extrabold dark:border-slate-800">
                        <dt>Total Pembayaran</dt>
                        <dd data-test="cart-grand-total">Rp {{ number_format($summary['grand_total'], 0, ',', '.') }}</dd>
                    </div>
                </dl>

                @if ($summary['has_unavailable_items'])
                    <p class="rounded-lg bg-red-100 p-3 text-xs font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300">
                        Sesuaikan item yang stoknya habis/berubah sebelum melanjutkan checkout.
                    </p>
                @elseif (Route::has('customer.checkout.show'))
                    <a
                        href="{{ route('customer.checkout.show') }}"
                        class="flex min-h-11 w-full items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                    >
                        Lanjut ke Checkout QRIS
                    </a>
                @else
                    <span class="flex min-h-11 w-full items-center justify-center rounded-lg border border-slate-300 px-4 text-xs font-semibold text-slate-500 dark:border-slate-700">
                        Siap Checkout QRIS (Tahap P3)
                    </span>
                @endif
            </aside>
        </div>
    @endif
</div>