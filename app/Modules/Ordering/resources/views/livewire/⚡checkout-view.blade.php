<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: KONFIRMASI CHECKOUT (`ordering::checkout-view`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan tinjauan akhir sebelum pelanggan mengonfirmasi pesanan:
 *   1. Informasi lokasi & jam pengambilan loket unit koperasi.
 *   2. Daftar item keranjang beserta snapshot harga, PPN, biaya, & total bayar.
 *   3. Aksi `placeOrder()`: menjalankan `CustomerCheckoutService::checkout()`
 *      secara atomik, lalu memanggil `PaymentService::initiateForOrder()` DI LUAR
 *      transaksi DB untuk menerbitkan QRIS Xendit, dan mengarahkan pelanggan
 *      ke halaman detail pembayaran (`customer.orders.show`).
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

    /**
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
     * Membuat pesanan secara atomik lalu langsung menerbitkan QRIS dinamis Xendit.
     * Jika Xendit sementara terkendala, pesanan tetap tersimpan aman dan pelanggan
     * diarahkan ke halaman detail pesanan untuk memuat ulang QRIS tanpa kehilangan pesanan.
     */
    public function placeOrder(): void
    {
        $this->resetErrorBag('checkout');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            // Tahap 1: Transaksi DB atomik (validasi stok, buat Order + OrderItem, potong stok, kosongkan keranjang)
            $order = app(CustomerCheckoutService::class)->checkout($customer, $this->koperasi);
        } catch (OrderingException $e) {
            unset($this->summary);
            $this->addError('checkout', $e->getMessage());

            return;
        }

        // Tahap 2: Panggil Xendit API DI LUAR transaksi DB agar tidak menahan lock MariaDB
        try {
            app(PaymentService::class)->initiateForOrder($order);
            session()->flash('status', "Pesanan {$order->order_number} berhasil dibuat. Silakan selesaikan pembayaran QRIS dalam 15 menit.");
        } catch (PaymentException $e) {
            session()->flash('warning', "Pesanan {$order->order_number} telah dibuat, namun QRIS Xendit belum dapat diterbitkan: {$e->getMessage()}");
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
        <a href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}" class="text-xs font-semibold text-slate-500 underline hover:text-slate-800 dark:hover:text-slate-200">
            ← Kembali ke Keranjang Belanja
        </a>
        <h1 class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">Konfirmasi Checkout</h1>
        <p class="mt-1 text-sm text-slate-500">Periksa kembali daftar barang, lokasi pengambilan loket, dan rincian tagihan QRIS Xendit Anda.</p>
    </div>

    @error('checkout')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    @if ($items->isEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Tidak ada barang untuk di-checkout"
                description="Keranjang Anda pada {{ $this->koperasi->name }} saat ini kosong."
            />
            <div class="mt-5">
                <a
                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasiSlug]) }}"
                    class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-5 text-sm font-bold text-white dark:bg-white dark:text-slate-900"
                >
                    Kembali ke Etalase Katalog
                </a>
            </div>
        </section>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Kolom Kiri: Info Pengambilan & Daftar Barang --}}
            <div class="space-y-5 lg:col-span-7">
                {{-- Informasi Loket Pengambilan & Pemesan --}}
                <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Lokasi Pengambilan (Pick-up di Loket)</h2>
                    <div class="mt-3 space-y-1 text-sm">
                        <p class="font-bold text-slate-900 dark:text-white">{{ $this->koperasi->name }}</p>
                        <p class="text-slate-600 dark:text-slate-400">{{ $this->koperasi->address }}</p>
                        <p class="font-mono text-xs text-slate-500">
                            Jam Layanan: {{ substr((string) $this->koperasi->open_time, 0, 5) }}–{{ substr((string) $this->koperasi->close_time, 0, 5) }} WIB
                            @if ($this->koperasi->phone) · Telp: {{ $this->koperasi->phone }} @endif
                        </p>
                    </div>

                    <div class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-400">
                        <p>Pemesan: <strong class="text-slate-900 dark:text-white">{{ $customer?->name }}</strong> ({{ $customer?->email }})</p>
                        <p class="mt-0.5">Notifikasi status pesanan dan tanda siap diambil akan dikirim ke surel di atas.</p>
                    </div>
                </section>

                {{-- Rincian Barang yang Dipesan --}}
                <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Daftar Barang ({{ $summary['total_quantity'] }} item)</h2>

                    <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($items as $item)
                            @php
                                $product = $item->product;
                                $issue = $issues[$item->id] ?? null;
                                $lineSubtotal = $product ? ((int) $product->price * (int) $item->quantity) : 0;
                            @endphp
                            <div wire:key="chk-item-{{ $item->id }}" class="py-3">
                                <div class="flex items-start justify-between gap-3 text-sm">
                                    <div>
                                        <p class="font-semibold text-slate-900 dark:text-white">{{ $product?->name ?? 'Produk tidak tersedia' }}</p>
                                        @if ($product)
                                            <p class="text-xs text-slate-500">
                                                {{ (int) $item->quantity }} {{ $product->unit?->name ?? 'pcs' }} × Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                                            </p>
                                        @endif
                                    </div>
                                    <p class="font-bold text-slate-900 dark:text-white">
                                        Rp {{ number_format($lineSubtotal, 0, ',', '.') }}
                                    </p>
                                </div>
                                @if ($issue)
                                    <p class="mt-1.5 text-xs font-semibold text-red-600">⚠ {{ $issue }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- Kolom Kanan: Metode Pembayaran & Ringkasan Tagihan --}}
            <aside class="lg:col-span-5">
                <div class="sticky top-24 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Rincian Pembayaran</h2>

                    <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs dark:border-slate-800 dark:bg-slate-800/60">
                        <p class="font-bold text-slate-800 dark:text-slate-100">Metode Pembayaran: QRIS Dinamis (Xendit)</p>
                        <p class="mt-1 text-slate-600 dark:text-slate-400">
                            Setelah tombol ditekan, stok langsung diamankan untuk Anda dan kode QRIS berlaku selama <strong>15 menit</strong>.
                        </p>
                    </div>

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
                            <dt class="text-base font-bold">Total Tagihan</dt>
                            <dd class="text-xl font-extrabold text-slate-900 dark:text-white">
                                Rp {{ number_format($totals['total_amount'], 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    @if (! $summary['can_checkout'])
                        <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-3 py-2.5 text-xs font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                            Terdapat syarat keranjang yang belum terpenuhi (stok atau minimum transaksi). Silakan kembali ke keranjang untuk menyesuaikan.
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
                            <span wire:loading.remove wire:target="placeOrder">Buat Pesanan &amp; Tampilkan QRIS</span>
                            <span wire:loading wire:target="placeOrder">Memproses Pesanan &amp; QRIS Xendit…</span>
                        </x-button>

                        <a
                            href="{{ route('customer.cart.show', ['koperasi' => $koperasiSlug]) }}"
                            class="flex min-h-11 w-full items-center justify-center rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                        >
                            Ubah Isi Keranjang
                        </a>
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>