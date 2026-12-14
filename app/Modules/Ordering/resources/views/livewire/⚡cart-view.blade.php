<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: KERANJANG BELANJA PELANGGAN (`ordering::cart-view`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka pengelolaan keranjang belanja pelanggan pada satu unit koperasi:
 *   1. Menampilkan daftar produk beserta harga satuan, subtotal, dan peringatan
 *      otomatis jika stok produk berkurang atau produk dinonaktifkan admin.
 *   2. Aksi tambah/kurang jumlah (`updateQty`), hapus baris (`removeItem`), dan
 *      kosongkan keranjang (`clearCart`) melalui `CustomerCartService`.
 *   3. Menampilkan rincian biaya transparan dari `NationalTariffService`
 *      (Subtotal, PPN %, Biaya Layanan %, Biaya Platform Tetap, Grand Total,
 *      serta pengecekan Minimum Transaksi).
 *   4. Tombol menuju halaman Checkout (otomatis aktif saat rute Tahap P3 terdaftar).
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\CustomerCartService`
 *   - Tarif nasional : `App\Modules\Pusat\Services\NationalTariffService`
 *   - Otorisasi      : Guard `customer` terverifikasi (dicek ulang pada `booted()`).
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

    /**
     * Ringkasan penuh keranjang (item, masalah stok, rincian tarif nasional, & flag siap checkout).
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return app(CustomerCartService::class)->summaryForKoperasi($customer, $this->koperasi);
    }

    /**
     * Menambah atau mengurangi kuantitas item keranjang berdasarkan delta (+1 / -1).
     */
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

    /**
     * Menghapus satu item dari keranjang belanja.
     */
    public function removeItem(int $cartItemId): void
    {
        $this->resetErrorBag('cart');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        app(CustomerCartService::class)->removeItem($customer, $this->koperasi, $cartItemId);
        unset($this->summary);
        session()->flash('status', 'Item berhasil dihapus dari keranjang belanja.');
    }

    /**
     * Mengosongkan seluruh isi keranjang pada unit koperasi ini.
     */
    public function clearCart(): void
    {
        $this->resetErrorBag('cart');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        app(CustomerCartService::class)->clearKoperasiCart($customer, $this->koperasi);
        unset($this->summary);
        session()->flash('status', 'Keranjang belanja pada unit koperasi ini telah dikosongkan.');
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
    {{-- Navigasi Balik & Judul Halaman --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('customer.catalog.show', ['koperasi' => $koperasiSlug]) }}" class="text-xs font-semibold text-slate-500 underline hover:text-slate-800 dark:hover:text-slate-200">
                ← Lanjut Belanja di {{ $this->koperasi->name }}
            </a>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">Keranjang Belanja</h1>
        </div>

        @if ($items->isNotEmpty())
            <button
                type="button"
                wire:click="clearCart"
                wire:confirm="Kosongkan seluruh item di keranjang {{ $this->koperasi->name }}?"
                class="min-h-11 rounded-lg border border-red-300 px-4 text-xs font-bold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-950/30"
            >
                Kosongkan Keranjang
            </button>
        @endif
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @error('cart')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if ($items->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Keranjang belanja masih kosong"
                description="Pilih produk kebutuhan Anda dari etalase {{ $this->koperasi->name }} terlebih dahulu."
            />
            <div class="mt-5">
                <a
                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasiSlug]) }}"
                    class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-5 text-sm font-bold text-white hover:bg-slate-800 dark:bg-white dark:text-slate-900"
                >
                    Lihat Katalog Produk
                </a>
            </div>
        </section>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Daftar Item Keranjang --}}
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
                            'rounded-2xl border bg-white p-4 dark:bg-slate-900',
                            'border-red-300 dark:border-red-800' => $issue !== null,
                            'border-slate-200 dark:border-slate-800' => $issue === null,
                        ])
                    >
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                            {{-- Thumbnail Produk --}}
                            <div class="h-16 w-16 shrink-0 overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                                @if ($imageUrl)
                                    <img src="{{ $imageUrl }}" alt="{{ $product?->name }}" class="h-full w-full object-cover" />
                                @else
                                    <div class="flex h-full w-full items-center justify-center text-[10px] font-bold uppercase text-slate-400">
                                        Item
                                    </div>
                                @endif
                            </div>

                            {{-- Nama & Harga --}}
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-bold text-slate-900 dark:text-white">
                                    {{ $product?->name ?? 'Produk tidak tersedia' }}
                                </p>
                                @if ($product)
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        Rp {{ number_format((int) $product->price, 0, ',', '.') }} / {{ $product->unit?->name ?? 'pcs' }}
                                        · Stok tersedia: {{ (int) $product->stock }}
                                    </p>
                                @endif
                            </div>

                            {{-- Pengatur Kuantitas & Hapus --}}
                            <div class="flex items-center justify-between gap-3 sm:justify-end">
                                <div class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        wire:click="adjustQty({{ $item->id }}, {{ (int) $item->quantity }}, -1)"
                                        class="min-h-11 min-w-11 rounded-lg border border-slate-300 text-base font-bold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                        aria-label="Kurangi jumlah"
                                    >
                                        −
                                    </button>
                                    <span class="w-10 text-center text-sm font-bold">{{ (int) $item->quantity }}</span>
                                    <button
                                        type="button"
                                        wire:click="adjustQty({{ $item->id }}, {{ (int) $item->quantity }}, 1)"
                                        class="min-h-11 min-w-11 rounded-lg border border-slate-300 text-base font-bold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                        aria-label="Tambah jumlah"
                                    >
                                        +
                                    </button>
                                </div>

                                <div class="min-w-[6.5rem] text-right">
                                    <p class="text-sm font-extrabold text-slate-900 dark:text-white">
                                        Rp {{ number_format($lineSubtotal, 0, ',', '.') }}
                                    </p>
                                    <button
                                        type="button"
                                        wire:click="removeItem({{ $item->id }})"
                                        class="mt-1 text-xs font-semibold text-red-600 underline hover:text-red-800"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if ($issue)
                            <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300">
                                ⚠ {{ $issue }}
                            </p>
                        @endif
                    </article>
                @endforeach
            </section>

            {{-- Ringkasan Pembayaran & Estimasi Tarif Nasional --}}
            <aside class="lg:col-span-5">
                <div class="sticky top-24 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Ringkasan Belanja</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Unit: {{ $this->koperasi->name }} ({{ $summary['total_quantity'] }} item)</p>

                    <dl class="mt-4 space-y-2.5 border-t border-slate-100 pt-4 text-sm dark:border-slate-800">
                        <div class="flex justify-between">
                            <dt class="text-slate-600 dark:text-slate-400">Subtotal Produk</dt>
                            <dd class="font-semibold">Rp {{ number_format($totals['subtotal'], 0, ',', '.') }}</dd>
                        </div>

                        @if ($totals['ppn_rate'] > 0)
                            <div class="flex justify-between">
                                <dt class="text-slate-600 dark:text-slate-400">PPN Nasional ({{ rtrim(rtrim(number_format($totals['ppn_rate'], 2, '.', ''), '0'), '.') }}%)</dt>
                                <dd class="font-semibold">Rp {{ number_format($totals['total_tax'], 0, ',', '.') }}</dd>
                            </div>
                        @endif

                        @if ($totals['total_fee'] > 0)
                            <div class="flex justify-between">
                                <dt class="text-slate-600 dark:text-slate-400">Biaya Layanan &amp; Platform</dt>
                                <dd class="font-semibold">Rp {{ number_format($totals['total_fee'], 0, ',', '.') }}</dd>
                            </div>
                        @endif

                        <div class="flex items-baseline justify-between border-t border-slate-200 pt-3 dark:border-slate-700">
                            <dt class="text-base font-bold">Total Bayar (QRIS)</dt>
                            <dd class="text-xl font-extrabold text-slate-900 dark:text-white">
                                Rp {{ number_format($totals['total_amount'], 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    @if (! $totals['meets_min_order'] && $totals['min_order_amount'] > 0)
                        <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-3 py-2.5 text-xs font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                            Minimum subtotal transaksi nasional adalah <strong>Rp {{ number_format($totals['min_order_amount'], 0, ',', '.') }}</strong>.
                            Tambahkan <strong>Rp {{ number_format($totals['min_order_amount'] - $totals['subtotal'], 0, ',', '.') }}</strong> lagi untuk melanjutkan checkout.
                        </div>
                    @endif

                    @if ($issues !== [])
                        <div class="mt-4 rounded-xl border border-red-300 bg-red-50 px-3 py-2.5 text-xs font-medium text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300">
                            Perbaiki atau hapus item yang bermasalah di sebelah kiri sebelum melanjutkan ke checkout.
                        </div>
                    @endif

                    <div class="mt-5">
                        @if ($hasCheckoutRoute && $summary['can_checkout'])
                            <a
                                href="{{ route('customer.checkout.show', ['koperasi' => $koperasiSlug]) }}"
                                class="flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                            >
                                Lanjut ke Checkout &amp; Bayar QRIS →
                            </a>
                        @elseif (! $hasCheckoutRoute)
                            <span class="flex min-h-11 w-full items-center justify-center rounded-xl border border-dashed border-slate-300 px-4 text-xs font-semibold text-slate-500 dark:border-slate-700">
                                Halaman Checkout &amp; QRIS Segera Aktif (Tahap P3)
                            </span>
                        @else
                            <button
                                type="button"
                                disabled
                                class="flex min-h-11 w-full cursor-not-allowed items-center justify-center rounded-xl bg-slate-200 px-4 text-sm font-bold text-slate-400 dark:bg-slate-800 dark:text-slate-600"
                            >
                                Lengkapi Syarat Keranjang Dahulu
                            </button>
                        @endif
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>