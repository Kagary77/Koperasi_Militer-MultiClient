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

    public function mount(int $orderId = 0): void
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
    public function order(): ?Order
    {
        if ($this->orderId <= 0) {
            return null;
        }

        /** @var Customer|null $customer */
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            return null;
        }

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->with(['koperasi', 'items'])
            ->where('customer_id', $customer->id)
            ->find($this->orderId);
    }

    #[Computed]
    public function payment(): ?Payment
    {
        if ($this->orderId <= 0) {
            return null;
        }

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
    $isPending = $order instanceof Order
        && $order->status === 'pending_payment'
        && $payment instanceof Payment
        && $payment->status === 'pending'
        && ! $payment->isExpired();
@endphp

<div
    class="space-y-6"
    @if ($isPending) wire:poll.3s="refreshPaymentStatus" @endif
>
    @if ($actionError)
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300" role="alert">
            {{ $actionError }}
        </div>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-col justify-between gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-start dark:border-slate-800">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pembayaran QRIS Dinamis</p>
                <h1 class="mt-0.5 text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white" data-test="qris-order-number">
                    {{ $order?->order_number ?? '-' }}
                </h1>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $order?->koperasi?->name }}</p>
            </div>

            @if ($order)
                <x-status-badge :status="$order->status">{{ str_replace('_', ' ', strtoupper($order->status)) }}</x-status-badge>
            @endif
        </div>

        <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
            <div class="flex flex-col items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 p-6 text-center dark:border-slate-800 dark:bg-slate-950">
                @if ($order?->status === 'paid' || ($payment && $payment->status === 'settled'))
                    <div class="space-y-2">
                        <p class="text-lg font-extrabold text-emerald-700 dark:text-emerald-400" data-test="qris-status-text">
                            Pembayaran Berhasil (Lunas)
                        </p>
                        <p class="text-sm text-slate-600 dark:text-slate-300">
                            Pesanan Anda telah terkonfirmasi dan sedang diproses koperasi.
                        </p>
                    </div>
                @elseif ($qrSvg && $isPending)
                    <div class="rounded-xl bg-white p-3.5 shadow-sm" data-test="qris-svg-container">
                        {!! $qrSvg !!}
                    </div>
                    <p class="mt-4 text-sm font-medium text-slate-700 dark:text-slate-300" data-test="qris-status-text">
                        Menunggu pembayaran QRIS (pembaruan otomatis tiap 3 detik)...
                    </p>
                @else
                    <div class="space-y-3.5">
                        <p class="text-sm font-bold text-amber-700 dark:text-amber-300" data-test="qris-status-text">
                            Kode QRIS tidak aktif atau telah kedaluwarsa.
                        </p>
                        @if ($order?->status === 'pending_payment')
                            <button
                                type="button"
                                wire:click="regenerateQris"
                                wire:loading.attr="disabled"
                                wire:target="regenerateQris"
                                class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:opacity-50 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                            >
                                Buat Ulang Kode QRIS
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            <div class="space-y-4">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Tagihan</p>
                    <p class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">
                        Rp {{ number_format((int) ($order?->total_amount ?? 0), 0, ',', '.') }}
                    </p>
                    @if ($payment)
                        <p class="mt-2 font-mono text-xs text-slate-500 dark:text-slate-400">Ref: {{ $payment->payment_reference }}</p>
                    @endif
                </div>

                <div class="space-y-2.5 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Item Pesanan</p>
                    @foreach ($order?->items ?? [] as $item)
                        <div class="flex justify-between gap-3 text-slate-700 dark:text-slate-300">
                            <span>{{ $item->product_name }} (&times;{{ $item->quantity }})</span>
                            <span class="font-semibold text-slate-900 dark:text-white">Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-2.5">
                    <button
                        type="button"
                        wire:click="refreshPaymentStatus"
                        wire:loading.attr="disabled"
                        wire:target="refreshPaymentStatus"
                        class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Periksa Status Sekarang
                    </button>

                    @if (Route::has('customer.orders.index'))
                        <a
                            href="{{ route('customer.orders.index') }}"
                            class="inline-flex min-h-11 items-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                        >
                            Riwayat Pesanan
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </section>
</div>
