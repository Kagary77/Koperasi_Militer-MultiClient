<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: KONFIRMASI CHECKOUT (`ordering::checkout-view`)
 * ============================================================================
 * Fungsi:
 *   Tinjauan akhir pesanan minimalis sebelum konfirmasi:
 *   1. Lokasi loket pengambilan & ringkasan barang.
 *   2. `placeOrder()`: menjalankan `CustomerCheckoutService::checkout()` secara
 *      atomik, lalu memanggil `PaymentService::initiateForOrder()` DI LUAR transaksi
 *      DB untuk menerbitkan QRIS Xendit dan mengarahkan ke `customer.orders.show`.
 *
 * Korelasi:
 *   - Layanan domain : `CustomerCartService`, `CustomerCheckoutService`, `PaymentService`.
 *   - Rute tujuan    : `customer.orders.show` (`/pelanggan/pesanan/{orderNumber}`).
 * ============================================================================
 */

use App\Models\Customer;
use App\Models\Koperasi;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\CustomerCartService;
use App\Modules\Ordering\Services\CustomerCheckoutService;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use Illuminate\Support\Facades\Auth;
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

    /**
     * Membuat pesanan atomik lalu menerbitkan QRIS dinamis Xendit di luar transaksi DB.
     */
    public function placeOrder(): void
    {
        $this->resetErrorBag('checkout');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            $order = app(CustomerCheckoutService::class)->checkout($customer, $this->koperasi);
        } catch (OrderingException $e) {
            unset($this->summary);
            $this->addError('checkout', $e->getMessage());

            return;
        }

        try {
            app(PaymentService::class)->initiateForOrder($order);
            session()->flash('status', "Pesanan {$order->order_number} dibuat. Selesaikan QRIS dalam 15 menit.");
        } catch (PaymentException $e) {
            session()->flash('warning', "Pesanan {$order->order_number} tersimpan, namun QRIS Xendit belum terbit: {$e->getMessage()}");
        }

        $this->redirectRoute('customer.orders.show', ['orderNumber' => $order->order_number]);
    }
};
?>

@php
    $summary = $this->summary;
    $items = $summary['items'];
    $issues = $summary['issues'];
    $totals = $summary['totals'];
    $customer = auth('customer')->user();
@endphp

<div class="space-y-6">
    <div>
        <a href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}" class="text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400">
            ← Kembali ke Keranjang
        </a>
        <h1 class="mt-1 text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">Konfirmasi Checkout</h1>
    </div>

    @error('checkout')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if ($items->isEmpty())
        <x-empty-state title="Keranjang kosong" description="Tambahkan barang terlebih dahulu sebelum checkout.">
            <x-slot:action>
                <a
                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasiSlug]) }}"
                    class="inline-flex min-h-10 items-center rounded-xl bg-brand-900 px-5 text-xs font-bold text-white dark:bg-brand-500 dark:text-brand-950"
                >
                    Ke Katalog →
                </a>
            </x-slot:action>
        </x-empty-state>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Kolom Kiri: Loket Pengambilan & Daftar Barang --}}
            <div class="space-y-5 lg:col-span-7">
                <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pick-up Loket</p>
                    <p class="mt-1.5 text-sm font-bold text-slate-900 dark:text-white">{{ $this->koperasi->name }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $this->koperasi->address }}</p>
                    <p class="mt-1 font-mono text-[11px] text-slate-400">
                        {{ substr((string) $this->koperasi->open_time, 0, 5) }}–{{ substr((string) $this->koperasi->close_time, 0, 5) }} WIB
                        @if ($this->koperasi->phone) · {{ $this->koperasi->phone }} @endif
                    </p>

                    <div class="mt-3.5 border-t border-slate-100 pt-3 text-xs text-slate-500 dark:border-slate-800">
                        Pemesan: <strong class="text-slate-800 dark:text-slate-200">{{ $customer?->name }}</strong>
                        <span class="font-mono text-[11px]">({{ $customer?->email }})</span>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Barang</h2>
                        <span class="text-xs text-slate-400 tabular-nums">{{ $summary['total_quantity'] }} item</span>
                    </div>

                    <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($items as $item)
                            @php
                                $product = $item->product;
                                $issue = $issues[$item->id] ?? null;
                                $lineSubtotal = $product ? ((int) $product->price * (int) $item->quantity) : 0;
                            @endphp
                            <div wire:key="chk-item-{{ $item->id }}" class="py-3">
                                <div class="flex items-start justify-between gap-3 text-xs">
                                    <div>
                                        <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $product?->name ?? 'Produk tidak tersedia' }}</p>
                                        @if ($product)
                                            <p class="text-slate-400 tabular-nums">
                                                {{ (int) $item->quantity }} {{ $product->unit?->name ?? 'pcs' }} × Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                                            </p>
                                        @endif
                                    </div>
                                    <p class="text-sm font-bold text-slate-900 tabular-nums dark:text-white">
                                        Rp {{ number_format($lineSubtotal, 0, ',', '.') }}
                                    </p>
                                </div>
                                @if ($issue)
                                    <p class="mt-1.5 text-xs font-semibold text-red-600">{{ $issue }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan: Pembayaran QRIS & Total --}}
            <aside class="lg:col-span-5">
                <div class="sticky top-24 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pembayaran</h2>

                    <div class="mt-3 flex items-center justify-between rounded-xl border border-brand-200/80 bg-brand-50/70 px-3.5 py-2.5 text-xs dark:border-brand-800/60 dark:bg-brand-950/30">
                        <span class="font-bold text-brand-900 dark:text-brand-300">QRIS Dinamis (Xendit)</span>
                        <span class="font-mono text-[11px] font-semibold text-brand-700 dark:text-brand-400">15 menit</span>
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
                            <dt class="text-sm font-bold text-slate-900 dark:text-white">Total Tagihan</dt>
                            <dd class="text-xl font-extrabold text-brand-900 tabular-nums dark:text-brand-400">
                                Rp {{ number_format($totals['total_amount'], 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    @if (! $summary['can_checkout'])
                        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                            Periksa kembali stok atau minimum transaksi di keranjang.
                        </div>
                    @endif

                    <div class="mt-5 space-y-2">
                        <x-button
                            type="button"
                            wire:click="placeOrder"
                            wire:loading.attr="disabled"
                            wire:target="placeOrder"
                            :disabled="! $summary['can_checkout']"
                            class="w-full"
                        >
                            <span wire:loading.remove wire:target="placeOrder">Bayar dengan QRIS</span>
                            <span wire:loading wire:target="placeOrder">Membuat QRIS Xendit…</span>
                        </x-button>

                        <a
                            href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}"
                            class="flex min-h-10 w-full items-center justify-center rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300"
                        >
                            Ubah Keranjang
                        </a>
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>