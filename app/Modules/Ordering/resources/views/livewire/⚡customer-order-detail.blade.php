<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: DETAIL PESANAN & QRIS XENDIT (`ordering::customer-order-detail`)
 * ============================================================================
 * Fungsi:
 *   Halaman pusat pelacakan & penyelesaian satu pesanan online milik pelanggan:
 *   1. Stepper status visual (`pending_payment -> paid -> processing -> ready -> completed`)
 *      atau banner alasan pembatalan jika berstatus `cancelled`.
 *   2. Panel Pembayaran QRIS Dinamis Xendit (khusus status `pending_payment`):
 *      - Menampilkan SVG QRIS (`QrisImage::svg`), nominal tepat, referensi, dan
 *        hitung mundur real-time 15 menit (Alpine.js).
 *      - Polling status 5 detik ke `PaymentService::syncStatus()` agar pelunasan
 *        segera terdeteksi bahkan pada lingkungan lokal Windows tanpa ngrok.
 *      - Tombol Simulasi Bayar (Xendit Sandbox) khusus lingkungan local/testing
 *        dengan kunci `xnd_development_*`.
 *      - Tombol Buat Ulang QRIS apabila tagihan belum terbit / gagal sebelumnya,
 *        serta tombol Batalkan Pesanan Mandiri (`CustomerCheckoutService::cancelPendingOrder`).
 *   3. Rincian item pesanan, rincian PPN & biaya, informasi loket pengambilan,
 *      serta pintasan pengajuan pengaduan (otomatis aktif di Tahap P4).
 *
 * Korelasi:
 *   - Layanan domain : `PaymentService`, `QrisImage`, `CustomerCheckoutService`.
 *   - Isolasi data   : Selalu memverifikasi `orders.customer_id === Auth::guard('customer')->id()`.
 * ============================================================================
 */

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\CustomerCheckoutService;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\QrisImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $orderId = 0;

    public function mount(int $orderId): void
    {
        $this->orderId = $orderId;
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

    /**
     * Memuat pesanan beserta unit koperasi dengan verifikasi kepemilikan `customer_id`.
     */
    #[Computed]
    public function order(): Order
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->with('koperasi')
            ->where('customer_id', $customer->id)
            ->findOrFail($this->orderId);
    }

    /**
     * Daftar rincian barang pada pesanan (immutable price & product name snapshot).
     *
     * @return Collection<int, OrderItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return OrderItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('order_id', $this->order->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * Tagihan pembayaran QRIS terbaru milik pesanan ini.
     */
    #[Computed]
    public function latestPayment(): ?Payment
    {
        return Payment::query()
            ->withoutGlobalScope('koperasi')
            ->where('order_id', $this->order->id)
            ->latest('id')
            ->first();
    }

    /**
     * Render string QRIS resmi dari Xendit menjadi gambar SVG tajam.
     */
    #[Computed]
    public function qrisSvg(): ?string
    {
        $payment = $this->latestPayment;

        if ($payment === null || $payment->status !== 'pending' || empty($payment->qris_payload)) {
            return null;
        }

        return app(QrisImage::class)->svg((string) $payment->qris_payload, 240);
    }

    /**
     * Tombol simulasi Xendit Sandbox hanya tersedia pada local/testing dengan kunci xnd_development_*.
     */
    #[Computed]
    public function canSimulateSandbox(): bool
    {
        return app()->environment(['local', 'testing'])
            && app(PaymentService::class)->isSandboxFor($this->order->koperasi);
    }

    /**
     * Menerbitkan QRIS Xendit baru apabila pesanan masih `pending_payment` dan belum punya QRIS aktif.
     */
    public function generateQris(): void
    {
        $this->resetErrorBag('payment');

        try {
            app(PaymentService::class)->initiateForOrder($this->order);
            unset($this->order, $this->latestPayment, $this->qrisSvg);
            session()->flash('status', 'Kode QRIS dinamis Xendit berhasil diterbitkan.');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    /**
     * Menyinkronkan status pembayaran QRIS langsung dari API Xendit (dipanggil tombol & polling 5 dtk).
     */
    public function refreshPaymentStatus(): void
    {
        $payment = $this->latestPayment;

        if ($payment !== null && $payment->status === 'pending') {
            $synced = app(PaymentService::class)->syncStatus($payment);
            unset($this->order, $this->latestPayment, $this->qrisSvg);

            if ($synced->isSettled()) {
                session()->flash('status', 'Pembayaran QRIS Anda telah dikonfirmasi! Pesanan segera disiapkan oleh petugas koperasi.');
            }

            return;
        }

        unset($this->order, $this->latestPayment, $this->qrisSvg);
    }

    /**
     * Menjalankan simulasi pembayaran QRIS resmi pada Xendit Sandbox.
     */
    public function simulateSandboxPayment(): void
    {
        abort_unless($this->canSimulateSandbox, 403);
        $this->resetErrorBag('payment');

        $payment = $this->latestPayment;
        if ($payment === null || $payment->status !== 'pending') {
            return;
        }

        try {
            $settled = app(PaymentService::class)->simulateSandboxPayment($payment);
            unset($this->order, $this->latestPayment, $this->qrisSvg);

            if ($settled->isSettled()) {
                session()->flash('status', 'Simulasi pembayaran Xendit Sandbox berhasil! Pesanan Anda kini berstatus DIBAYAR.');
            }
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    /**
     * Membatalkan pesanan secara mandiri selama status masih `pending_payment`.
     */
    public function cancelOrder(): void
    {
        $this->resetErrorBag('payment');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            app(CustomerCheckoutService::class)->cancelPendingOrder($customer, $this->order);
            unset($this->order, $this->latestPayment, $this->qrisSvg);
            session()->flash('status', 'Pesanan berhasil dibatalkan dan stok barang telah dikembalikan.');
        } catch (OrderingException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }
};
?>

@php
    $order = $this->order;
    $koperasi = $order->koperasi;
    $payment = $this->latestPayment;
    $subtotal = (int) $this->items->sum('subtotal');
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');

    $steps = [
        'pending_payment' => 'Menunggu Bayar',
        'paid' => 'Dibayar',
        'processing' => 'Disiapkan',
        'ready' => 'Siap Diambil',
        'completed' => 'Selesai',
    ];
    $stepKeys = array_keys($steps);
    $currentStepIndex = array_search($order->status, $stepKeys, true);
    $hasComplaintsRoute = Route::has('customer.complaints.index');
@endphp

<div class="space-y-6" @if ($order->status === 'pending_payment') wire:poll.5s="refreshPaymentStatus" @endif>
    {{-- Header Nomor Pesanan & Navigasi Balik --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('customer.orders.index') }}" class="text-xs font-semibold text-slate-500 underline hover:text-slate-800 dark:hover:text-slate-200">
                ← Kembali ke Daftar Pesanan
            </a>
            <h1 class="mt-1 font-mono text-2xl font-extrabold text-slate-900 dark:text-white">{{ $order->order_number }}</h1>
            <p class="mt-0.5 text-xs text-slate-500">
                Dipesan pada {{ optional($order->created_at)?->setTimezone($tz)->format('d M Y, H:i') }} WIB · {{ $koperasi?->name }}
            </p>
        </div>

        @if ($hasComplaintsRoute && $order->status !== 'pending_payment')
            <a
                href="{{ route('customer.complaints.index', ['order' => $order->order_number]) }}"
                class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                Ajukan Pengaduan Pesanan Ini
            </a>
        @endif
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @error('payment')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Stepper Progres Status Pesanan --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        @if ($order->status === 'cancelled')
            <div class="rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-800 dark:bg-red-950/40">
                <p class="text-sm font-extrabold text-red-800 dark:text-red-300">Pesanan Dibatalkan</p>
                <p class="mt-1 text-xs text-red-700 dark:text-red-300">
                    Alasan: {{ $order->cancellation_reason ?: 'Pesanan dibatalkan.' }}
                </p>
            </div>
        @else
            <ol class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                @foreach ($steps as $key => $label)
                    @php
                        $idx = array_search($key, $stepKeys, true);
                        $reached = $currentStepIndex !== false && $idx <= $currentStepIndex;
                        $isCurrent = $order->status === $key;
                    @endphp
                    <li @class([
                        'rounded-xl border p-3 text-center transition',
                        'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $isCurrent,
                        'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300' => $reached && ! $isCurrent,
                        'border-slate-200 bg-slate-50 text-slate-400 dark:border-slate-800 dark:bg-slate-800/40' => ! $reached,
                    ])>
                        <p class="text-[11px] font-bold uppercase">{{ $idx + 1 }}. {{ $label }}</p>
                    </li>
                @endforeach
            </ol>

            @if ($order->status === 'ready')
                <div class="mt-4 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                    <p class="font-extrabold">Pesanan Anda Sudah SIAP DIAMBIL di Loket!</p>
                    <p class="mt-1 text-xs">
                        Tunjukkan nomor pesanan <strong class="font-mono">{{ $order->order_number }}</strong> kepada petugas di
                        <strong>{{ $koperasi?->name }}</strong> ({{ $koperasi?->address }}).
                    </p>
                </div>
            @endif
        @endif
    </section>

    {{-- Panel Pembayaran QRIS Dinamis Xendit (Khusus Status pending_payment) --}}
    @if ($order->status === 'pending_payment')
        <section
            data-test="customer-qris-panel"
            class="rounded-2xl border-2 border-slate-900 bg-white p-6 dark:border-slate-200 dark:bg-slate-900"
        >
            @if ($payment && $payment->status === 'pending' && ! $payment->isExpired() && $this->qrisSvg)
                @php($expiresTs = $payment->expired_at->getTimestamp() * 1000)
                <div class="flex flex-col items-center gap-6 md:flex-row md:items-start">
                    {{-- Gambar QRIS SVG --}}
                    <div class="shrink-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                        {!! $this->qrisSvg !!}
                    </div>

                    {{-- Informasi Tagihan & Hitung Mundur 15 Menit --}}
                    <div class="flex-1 space-y-3 text-center md:text-left">
                        <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                            Menunggu Pembayaran QRIS Xendit
                        </span>

                        <p class="text-3xl font-extrabold text-slate-900 dark:text-white">
                            Rp {{ number_format((int) $payment->amount, 0, ',', '.') }}
                        </p>

                        <p class="font-mono text-xs text-slate-500">
                            Referensi: {{ $payment->payment_reference }}
                            @if ($payment->provider_payment_id) · ID Xendit: {{ $payment->provider_payment_id }} @endif
                        </p>

                        {{-- Hitung Mundur Waktu Tersisa (Alpine.js) --}}
                        <div
                            x-data="{
                                target: {{ $expiresTs }},
                                remaining: '',
                                update() {
                                    const diff = Math.max(0, Math.floor((this.target - Date.now()) / 1000));
                                    const m = String(Math.floor(diff / 60)).padStart(2, '0');
                                    const s = String(diff % 60).padStart(2, '0');
                                    this.remaining = diff > 0 ? `${m}:${s}` : '00:00 (Kedaluwarsa)';
                                }
                            }"
                            x-init="update(); setInterval(() => update(), 1000)"
                            class="inline-flex items-center gap-2 rounded-lg bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200"
                        >
                            <span>Sisa Waktu Pembayaran:</span>
                            <span x-text="remaining" class="font-mono text-sm font-extrabold text-red-600 dark:text-red-400"></span>
                            <span class="text-slate-500">(s.d. {{ $payment->expired_at->setTimezone($tz)->format('H:i:s') }} WIB)</span>
                        </div>

                        <p class="text-xs text-slate-500">
                            Pindai kode QR di atas menggunakan aplikasi e-Wallet atau Mobile Banking yang mendukung QRIS. Status pembayaran diperbarui otomatis setiap 5 detik.
                        </p>

                        <div class="flex flex-wrap justify-center gap-2 pt-2 md:justify-start">
                            <x-button type="button" variant="secondary" wire:click="refreshPaymentStatus">
                                Cek Status Pembayaran
                            </x-button>

                            @if ($this->canSimulateSandbox)
                                <x-button type="button" wire:click="simulateSandboxPayment">
                                    Simulasi Bayar (Xendit Sandbox)
                                </x-button>
                            @endif

                            <button
                                type="button"
                                wire:click="cancelOrder"
                                wire:confirm="Batalkan pesanan {{ $order->order_number }}?"
                                class="min-h-11 rounded-lg border border-red-300 px-4 text-xs font-bold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-950/30"
                            >
                                Batalkan Pesanan
                            </button>
                        </div>
                    </div>
                </div>
            @else
                <div class="space-y-3 text-center">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Kode QRIS Xendit Belum Aktif</h2>
                    <p class="text-xs text-slate-500">
                        Klik tombol di bawah untuk menerbitkan kode QRIS dinamis baru, atau batalkan pesanan jika Anda tidak jadi melanjutkan.
                    </p>
                    <div class="flex flex-wrap justify-center gap-2 pt-2">
                        <x-button type="button" wire:click="generateQris">Terbitkan Kode QRIS Xendit</x-button>
                        <button
                            type="button"
                            wire:click="cancelOrder"
                            wire:confirm="Batalkan pesanan {{ $order->order_number }}?"
                            class="min-h-11 rounded-lg border border-red-300 px-4 text-xs font-bold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400"
                        >
                            Batalkan Pesanan
                        </button>
                    </div>
                </div>
            @endif
        </section>
    @endif

    {{-- Grid Rincian Barang & Info Loket / Ringkasan Biaya --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        {{-- Tabel Rincian Barang --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-7 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Rincian Item Pesanan</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                        <tr>
                            <th class="py-2 pe-3">Produk</th>
                            <th class="py-2 pe-3 text-right">Harga</th>
                            <th class="py-2 pe-3 text-right">Qty</th>
                            <th class="py-2 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($this->items as $item)
                            <tr wire:key="ord-item-{{ $item->id }}">
                                <td class="py-3 pe-3 font-semibold text-slate-900 dark:text-white">{{ $item->product_name }}</td>
                                <td class="py-3 pe-3 text-right text-slate-600 dark:text-slate-400">
                                    Rp {{ number_format((int) $item->price_snapshot, 0, ',', '.') }}
                                </td>
                                <td class="py-3 pe-3 text-right font-mono">{{ (int) $item->quantity }}</td>
                                <td class="py-3 text-right font-bold">
                                    Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Ringkasan Tagihan & Info Unit Koperasi --}}
        <aside class="space-y-5 lg:col-span-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Ringkasan Tagihan</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-slate-600 dark:text-slate-400">Subtotal Barang</dt>
                        <dd class="font-semibold">Rp {{ number_format($subtotal, 0, ',', '.') }}</dd>
                    </div>
                    @if ((int) $order->total_tax > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-600 dark:text-slate-400">PPN ({{ rtrim(rtrim(number_format((float) $order->tax_rate_snapshot, 2, '.', ''), '0'), '.') }}%)</dt>
                            <dd class="font-semibold">Rp {{ number_format((int) $order->total_tax, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    @if ((int) $order->total_fee > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-600 dark:text-slate-400">Biaya Layanan &amp; Platform</dt>
                            <dd class="font-semibold">Rp {{ number_format((int) $order->total_fee, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    <div class="flex items-baseline justify-between border-t border-slate-200 pt-3 dark:border-slate-700">
                        <dt class="font-bold">Total Pembayaran</dt>
                        <dd class="text-lg font-extrabold text-slate-900 dark:text-white">
                            Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>

                @if ($payment && $payment->isSettled())
                    <div class="mt-4 rounded-xl bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Lunas via QRIS Xendit pada {{ optional($payment->paid_at)?->setTimezone($tz)->format('d M Y, H:i:s') }} WIB
                    </div>
                @endif
            </section>

            @if ($koperasi)
                <section class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Loket Pengambilan Koperasi</h2>
                    <p class="mt-2 font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</p>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">{{ $koperasi->address }}</p>
                    <p class="mt-1 font-mono text-xs text-slate-500">
                        Buka {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }} WIB
                        @if ($koperasi->phone) · {{ $koperasi->phone }} @endif
                    </p>
                </section>
            @endif
        </aside>
    </div>
</div>