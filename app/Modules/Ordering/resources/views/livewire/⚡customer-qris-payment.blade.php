<?php

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\QrisImage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $orderId = 0;

    public ?string $actionError = null;

    public function mount(int $orderId): void
    {
        $this->orderId = $orderId;
    }

    public function refreshPaymentStatus(): void
    {
        $this->actionError = null;
        unset($this->order, $this->payment, $this->qrSvg);
    }

    public function regenerateQris(): void
    {
        $this->actionError = null;

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->findOrFail($this->orderId);

        try {
            app(PaymentService::class)->initiateForOrder($order);
            unset($this->order, $this->payment, $this->qrSvg);
        } catch (PaymentException $e) {
            $this->actionError = $e->getMessage();
        }
    }

    #[Computed]
    public function order(): Order
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->with(['koperasi', 'items'])
            ->where('customer_id', $customer->id)
            ->findOrFail($this->orderId);
    }

    #[Computed]
    public function payment(): ?Payment
    {
        return Payment::query()
            ->where('order_id', $this->orderId)
            ->latest('id')
            ->first();
    }

    #[Computed]
    public function qrSvg(): ?string
    {
        $payment = $this->payment;

        if (! $payment instanceof Payment || empty($payment->qris_payload)) {
            return null;
        }

        return app(QrisImage::class)->svg((string) $payment->qris_payload, 260);
    }
};
?>

@php
    $order = $this->order;
    $payment = $this->payment;
    $qrSvg = $this->qrSvg;
    $isPending = $order->status === 'pending_payment' && $payment instanceof Payment && $payment->status === 'pending' && ! $payment->isExpired();
@endphp

<div
    class="space-y-5"
    @if ($isPending) wire:poll.3s="refreshPaymentStatus" @endif
>
    @if ($actionError)
        <div class="rounded-xl bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">
            {{ $actionError }}
        </div>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pembayaran QRIS Dinamis</p>
                <h1 class="text-xl font-extrabold" data-test="qris-order-number">{{ $order->order_number }}</h1>
                <p class="text-xs text-slate-500">{{ $order->koperasi?->name }}</p>
            </div>

            <x-status-badge :status="$order->status">{{ str_replace('_', ' ', strtoupper($order->status)) }}</x-status-badge>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
            {{-- Panel SVG QRIS --}}
            <div class="flex flex-col items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-6 text-center dark:border-slate-800 dark:bg-slate-950">
                @if ($order->status === 'paid' || ($payment && $payment->status === 'settled'))
                    <div class="space-y-2">
                        <p class="text-lg font-extrabold text-emerald-700 dark:text-emerald-400" data-test="qris-status-text">Pembayaran Berhasil (Lunas)</p>
                        <p class="text-xs text-slate-500">Pesanan Anda telah terkonfirmasi dan sedang diproses koperasi.</p>
                    </div>
                @elseif ($qrSvg && $isPending)
                    <div class="rounded-xl bg-white p-3 shadow-sm" data-test="qris-svg-container">
                        {!! $qrSvg !!}
                    </div>
                    <p class="mt-3 text-xs font-medium text-slate-600 dark:text-slate-300" data-test="qris-status-text">
                        Menunggu pembayaran QRIS (pembaruan otomatis tiap 3 detik)…
                    </p>
                    @if ($payment?->expired_at)
                        <p class="mt-1 font-mono text-xs text-slate-500">
                            Berlaku s/d {{ $payment->expired_at->setTimezone(config('app.display_timezone'))->format('H:i:s') }} WIB
                        </p>
                    @endif
                @else
                    <div class="space-y-3">
                        <p class="text-sm font-bold text-amber-700 dark:text-amber-300" data-test="qris-status-text">
                            Kode QRIS tidak aktif atau telah kedaluwarsa.
                        </p>
                        @if ($order->status === 'pending_payment')
                            <button
                                type="button"
                                wire:click="regenerateQris"
                                class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-4 text-xs font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                            >
                                Buat Ulang Kode QRIS
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Rincian Pesanan & Referensi --}}
            <div class="space-y-4">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <p class="text-xs text-slate-500">Total Tagihan</p>
                    <p class="mt-1 text-2xl font-extrabold">Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}</p>
                    @if ($payment)
                        <p class="mt-2 font-mono text-xs text-slate-500">Ref: {{ $payment->payment_reference }}</p>
                    @endif
                </div>

                <div class="space-y-2 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Item Pesanan</p>
                    @foreach ($order->items as $item)
                        <div class="flex justify-between gap-2">
                            <span>{{ $item->product_name }} (×{{ $item->quantity }})</span>
                            <span class="font-semibold">Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        wire:click="refreshPaymentStatus"
                        class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                    >
                        Periksa Status Sekarang
                    </button>

                    @if (Route::has('customer.orders.index'))
                        <a
                            href="{{ route('customer.orders.index') }}"
                            class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-4 text-xs font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                        >
                            Riwayat Pesanan
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </section>
</div>