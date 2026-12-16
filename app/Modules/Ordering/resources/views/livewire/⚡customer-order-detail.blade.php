<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: DETAIL PESANAN & QRIS XENDIT (`ordering::customer-order-detail`)
 * ============================================================================
 * Fungsi:
 *   Halaman pusat pelacakan & penyelesaian pesanan online pelanggan:
 *   1. Stepper status (`pending_payment -> paid -> processing -> ready -> completed`)
 *      atau banner alasan pembatalan jika `cancelled`.
 *   2. Panel QRIS Dinamis Xendit (khusus `pending_payment`) lengkap dengan SVG,
 *      hitung mundur 15 menit (Alpine.js), polling 5 dtk (`syncStatus`), tombol
 *      Simulasi Sandbox (local/testing), & pembatalan mandiri.
 *   3. Rincian barang, tarif nasional, info loket, & pintasan pengaduan.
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

    /** @return Collection<int, OrderItem> */
    #[Computed]
    public function items(): Collection
    {
        return OrderItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('order_id', $this->order->id)
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function latestPayment(): ?Payment
    {
        return Payment::query()
            ->withoutGlobalScope('koperasi')
            ->where('order_id', $this->order->id)
            ->latest('id')
            ->first();
    }

    #[Computed]
    public function qrisSvg(): ?string
    {
        $payment = $this->latestPayment;

        if ($payment === null || $payment->status !== 'pending' || empty($payment->qris_payload)) {
            return null;
        }

        return app(QrisImage::class)->svg((string) $payment->qris_payload, 230);
    }

    #[Computed]
    public function canSimulateSandbox(): bool
    {
        return app()->environment(['local', 'testing'])
            && app(PaymentService::class)->isSandboxFor($this->order->koperasi);
    }

    public function generateQris(): void
    {
        $this->resetErrorBag('payment');

        try {
            app(PaymentService::class)->initiateForOrder($this->order);
            unset($this->order, $this->latestPayment, $this->qrisSvg);
            session()->flash('status', 'Kode QRIS dinamis Xendit diterbitkan.');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function refreshPaymentStatus(): void
    {
        $payment = $this->latestPayment;

        if ($payment !== null && $payment->status === 'pending') {
            $synced = app(PaymentService::class)->syncStatus($payment);
            unset($this->order, $this->latestPayment, $this->qrisSvg);

            if ($synced->isSettled()) {
                session()->flash('status', 'Pembayaran QRIS lunas! Pesanan segera disiapkan.');
            }

            return;
        }

        unset($this->order, $this->latestPayment, $this->qrisSvg);
    }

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
                session()->flash('status', 'Simulasi Xendit Sandbox berhasil! Pesanan kini berstatus Dibayar.');
            }
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function cancelOrder(): void
    {
        $this->resetErrorBag('payment');
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            app(CustomerCheckoutService::class)->cancelPendingOrder($customer, $this->order);
            unset($this->order, $this->latestPayment, $this->qrisSvg);
            session()->flash('status', 'Pesanan dibatalkan dan stok dikembalikan.');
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
        'pending_payment' => 'Bayar',
        'paid' => 'Dibayar',
        'processing' => 'Disiapkan',
        'ready' => 'Siap Ambil',
        'completed' => 'Selesai',
    ];
    $stepKeys = array_keys($steps);
    $currentStepIndex = array_search($order->status, $stepKeys, true);
    $hasComplaintsRoute = Route::has('customer.complaints.index');
@endphp

<div class="space-y-6" @if ($order->status === 'pending_payment') wire:poll.5s="refreshPaymentStatus" @endif>
    {{-- Header Nomor Pesanan --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('customer.orders.index') }}" class="text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400">
                ← Daftar Pesanan
            </a>
            <h1 class="mt-1 font-mono text-xl font-extrabold text-slate-900 sm:text-2xl dark:text-white">{{ $order->order_number }}</h1>
            <p class="mt-0.5 text-xs text-slate-400">
                {{ optional($order->created_at)?->setTimezone($tz)->format('d M Y, H:i') }} WIB · {{ $koperasi?->name }}
            </p>
        </div>

        @if ($hasComplaintsRoute && $order->status !== 'pending_payment')
            <a
                href="{{ route('customer.complaints.index', ['order' => $order->order_number]) }}"
                class="inline-flex min-h-10 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
            >
                Ajukan Pengaduan
            </a>
        @endif
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('payment')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Stepper Status --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        @if ($order->status === 'cancelled')
            <div class="rounded-xl border border-red-200 bg-red-50/80 p-4 dark:border-red-900/60 dark:bg-red-950/30">
                <p class="text-sm font-bold text-red-700 dark:text-red-300">Pesanan Dibatalkan</p>
                <p class="mt-1 text-xs text-red-600 dark:text-red-300">
                    {{ $order->cancellation_reason ?: 'Pesanan telah dibatalkan.' }}
                </p>
            </div>
        @else
            <ol class="grid grid-cols-2 gap-2.5 sm:grid-cols-5">
                @foreach ($steps as $key => $label)
                    @php
                        $idx = array_search($key, $stepKeys, true);
                        $reached = $currentStepIndex !== false && $idx <= $currentStepIndex;
                        $isCurrent = $order->status === $key;
                    @endphp
                    <li @class([
                        'rounded-xl border px-3 py-2.5 text-center transition',
                        'border-brand-900 bg-brand-900 text-white shadow-2xs dark:border-brand-500 dark:bg-brand-500 dark:text-brand-950' => $isCurrent,
                        'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300' => $reached && ! $isCurrent,
                        'border-slate-200/80 bg-canvas text-slate-400 dark:border-slate-800 dark:bg-slate-950' => ! $reached,
                    ])>
                        <p class="text-[11px] font-bold">{{ $idx + 1 }}. {{ $label }}</p>
                    </li>
                @endforeach
            </ol>

            @if ($order->status === 'ready')
                <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50/80 p-4 text-xs text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                    <p class="text-sm font-bold">Siap Diambil di Loket</p>
                    <p class="mt-0.5">
                        Tunjukkan <strong class="font-mono">{{ $order->order_number }}</strong> di <strong>{{ $koperasi?->name }}</strong>.
                    </p>
                </div>
            @endif
        @endif
    </section>

    {{-- Panel Pembayaran QRIS Dinamis Xendit --}}
    @if ($order->status === 'pending_payment')
        <section
            data-test="customer-qris-panel"
            class="rounded-2xl border-2 border-brand-900 bg-white p-6 shadow-xs dark:border-brand-500 dark:bg-slate-900"
        >
            @if ($payment && $payment->status === 'pending' && ! $payment->isExpired() && $this->qrisSvg)
                @php($expiresTs = $payment->expired_at->getTimestamp() * 1000)
                <div class="flex flex-col items-center gap-6 md:flex-row md:items-start">
                    <div class="shrink-0 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-2xs">
                        {!! $this->qrisSvg !!}
                    </div>

                    <div class="flex-1 space-y-3 text-center md:text-left">
                        <div class="flex flex-wrap items-center justify-center gap-2 md:justify-start">
                            <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-bold text-brand-900 dark:bg-brand-900/40 dark:text-brand-300">
                                QRIS Xendit
                            </span>
                            <x-status-badge status="pending">Menunggu Bayar</x-status-badge>
                        </div>

                        <p class="text-3xl font-extrabold text-slate-900 tabular-nums dark:text-white">
                            Rp {{ number_format((int) $payment->amount, 0, ',', '.') }}
                        </p>

                        <p class="font-mono text-[11px] text-slate-400">
                            {{ $payment->payment_reference }}
                            @if ($payment->provider_payment_id) · {{ $payment->provider_payment_id }} @endif
                        </p>

                        {{-- Hitung Mundur Real-Time (Alpine.js) --}}
                        <div
                            x-data="{
                                target: {{ $expiresTs }},
                                remaining: '',
                                update() {
                                    const diff = Math.max(0, Math.floor((this.target - Date.now()) / 1000));
                                    const m = String(Math.floor(diff / 60)).padStart(2, '0');
                                    const s = String(diff % 60).padStart(2, '0');
                                    this.remaining = diff > 0 ? `${m}:${s}` : '00:00';
                                }
                            }"
                            x-init="update(); setInterval(() => update(), 1000)"
                            class="inline-flex items-center gap-2 rounded-xl bg-canvas px-3.5 py-2 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                        >
                            <span>Batas waktu</span>
                            <span x-text="remaining" class="font-mono text-sm font-extrabold text-red-600 tabular-nums dark:text-red-400"></span>
                            <span class="font-mono text-[11px] text-slate-400">({{ $payment->expired_at->setTimezone($tz)->format('H:i') }} WIB)</span>
                        </div>

                        <div class="flex flex-wrap justify-center gap-2 pt-2 md:justify-start">
                            <x-button type="button" variant="secondary" wire:click="refreshPaymentStatus">
                                Cek Status
                            </x-button>

                            @if ($this->canSimulateSandbox)
                                <x-button type="button" wire:click="simulateSandboxPayment">
                                    Simulasi Bayar Sandbox
                                </x-button>
                            @endif

                            <x-button
                                type="button"
                                variant="soft-danger"
                                wire:click="cancelOrder"
                                wire:confirm="Batalkan pesanan {{ $order->order_number }}?"
                            >
                                Batalkan
                            </x-button>
                        </div>
                    </div>
                </div>
            @else
                <div class="space-y-3 text-center">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">QRIS Belum Aktif</h2>
                    <div class="flex flex-wrap justify-center gap-2 pt-1">
                        <x-button type="button" wire:click="generateQris">Terbitkan QRIS Xendit</x-button>
                        <x-button
                            type="button"
                            variant="soft-danger"
                            wire:click="cancelOrder"
                            wire:confirm="Batalkan pesanan {{ $order->order_number }}?"
                        >
                            Batalkan
                        </x-button>
                    </div>
                </div>
            @endif
        </section>
    @endif

    {{-- Grid Rincian Barang & Ringkasan Tagihan --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs lg:col-span-7 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Rincian Item</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                        <tr>
                            <th class="pb-2.5 pe-3 font-semibold">Produk</th>
                            <th class="pb-2.5 pe-3 text-right font-semibold">Harga</th>
                            <th class="pb-2.5 pe-3 text-right font-semibold">Qty</th>
                            <th class="pb-2.5 text-right font-semibold">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        @foreach ($this->items as $item)
                            <tr wire:key="ord-item-{{ $item->id }}">
                                <td class="py-3 pe-3 text-sm font-semibold text-slate-900 dark:text-white">{{ $item->product_name }}</td>
                                <td class="py-3 pe-3 text-right text-slate-500 tabular-nums">
                                    Rp {{ number_format((int) $item->price_snapshot, 0, ',', '.') }}
                                </td>
                                <td class="py-3 pe-3 text-right font-mono tabular-nums">{{ (int) $item->quantity }}</td>
                                <td class="py-3 text-right font-bold text-slate-900 tabular-nums dark:text-white">
                                    Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="space-y-5 lg:col-span-5">
            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Ringkasan Tagihan</h2>
                <dl class="mt-3 space-y-2 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($subtotal, 0, ',', '.') }}</dd>
                    </div>
                    @if ((int) $order->total_tax > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">PPN ({{ rtrim(rtrim(number_format((float) $order->tax_rate_snapshot, 2, '.', ''), '0'), '.') }}%)</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format((int) $order->total_tax, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    @if ((int) $order->total_fee > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Biaya Layanan</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format((int) $order->total_fee, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    <div class="flex items-baseline justify-between border-t border-slate-100 pt-3 dark:border-slate-800">
                        <dt class="text-sm font-bold text-slate-900 dark:text-white">Total</dt>
                        <dd class="text-lg font-extrabold text-brand-900 tabular-nums dark:text-brand-400">
                            Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>

                @if ($payment && $payment->isSettled())
                    <div class="mt-4 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Lunas via QRIS · {{ optional($payment->paid_at)?->setTimezone($tz)->format('d/m/Y H:i') }} WIB
                    </div>
                @endif
            </section>

            @if ($koperasi)
                <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Loket Pengambilan</p>
                    <p class="mt-1.5 text-sm font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $koperasi->address }}</p>
                    <p class="mt-1 font-mono text-[11px] text-slate-400">
                        {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }} WIB
                        @if ($koperasi->phone) · {{ $koperasi->phone }} @endif
                    </p>
                </section>
            @endif
        </aside>
    </div>
</div>