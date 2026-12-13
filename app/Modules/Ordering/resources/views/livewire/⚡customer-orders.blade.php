<?php

use App\Models\Customer;
use App\Models\Order;
use App\Modules\Ordering\Services\OrderCancellationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $statusFilter = '';

    /** @var array<int, string> */
    public array $cancelReasons = [];

    public ?string $feedback = null;

    public function booted(): void
    {
        abort_unless(Auth::guard('customer')->user() instanceof Customer, 403);
    }

    public function cancelOrder(int $orderId): void
    {
        $this->resetErrorBag();
        $this->feedback = null;

        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        try {
            $reason = $this->cancelReasons[$orderId] ?? null;
            app(OrderCancellationService::class)->cancelPendingOrder($customer, $orderId, $reason);

            unset($this->cancelReasons[$orderId], $this->orders);
            $this->feedback = 'Pesanan berhasil dibatalkan dan stok produk telah dikembalikan.';
        } catch (ValidationException $e) {
            $this->addError('orders', collect($e->errors())->flatten()->first() ?? 'Gagal membatalkan pesanan.');
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Order>
     */
    #[Computed]
    public function orders()
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->with(['koperasi', 'items', 'latestPayment'])
            ->where('customer_id', $customer->id)
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->latest('id')
            ->get();
    }
};
?>

<div class="space-y-6">
    @if ($feedback)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200" role="status">
            {{ $feedback }}
        </div>
    @endif

    @error('orders')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm font-medium text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    <section class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:p-6 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Riwayat Pesanan</h1>
            <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                Pantau status pesanan online, pembayaran QRIS, atau batalkan pesanan yang belum dibayar.
            </p>
        </div>

        <div class="w-full sm:w-60">
            <label for="statusFilter" class="sr-only">Filter Status</label>
            <select
                id="statusFilter"
                wire:model.live="statusFilter"
                class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 focus:border-slate-500 focus:outline-none dark:border-slate-600 dark:bg-slate-800 dark:text-white"
            >
                <option value="">Semua Status</option>
                <option value="pending_payment">Menunggu Pembayaran</option>
                <option value="paid">Lunas / Dibayar</option>
                <option value="processing">Diproses</option>
                <option value="ready">Siap Diambil</option>
                <option value="completed">Selesai</option>
                <option value="cancelled">Dibatalkan</option>
            </select>
        </div>
    </section>

    <section class="space-y-5">
        @forelse ($this->orders as $order)
            <article
                wire:key="order-row-{{ $order->id }}"
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="flex flex-col justify-between gap-3 border-b border-slate-100 pb-4 sm:flex-row sm:items-start dark:border-slate-800">
                    <div>
                        <p class="font-mono text-sm font-extrabold text-slate-900 dark:text-white">{{ $order->order_number }}</p>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            {{ $order->koperasi?->name }} &bull; {{ $order->created_at?->setTimezone(config('app.display_timezone'))->format('d M Y H:i') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-status-badge :status="$order->status">{{ str_replace('_', ' ', strtoupper($order->status)) }}</x-status-badge>
                        <span class="text-base font-extrabold text-slate-900 dark:text-white">
                            Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                        </span>
                    </div>
                </div>

                <div class="mt-4 space-y-2 text-sm">
                    @foreach ($order->items as $item)
                        <div class="flex justify-between gap-3 text-slate-700 dark:text-slate-300">
                            <span>{{ $item->product_name }} &times; {{ $item->quantity }}</span>
                            <span class="font-medium text-slate-900 dark:text-white">Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                @if ($order->status === 'cancelled' && $order->cancellation_reason)
                    <p class="mt-4 rounded-xl bg-slate-100 px-4 py-2.5 text-sm text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                        Alasan pembatalan: {{ $order->cancellation_reason }}
                    </p>
                @endif

                <div class="mt-5 flex flex-col justify-between gap-3 border-t border-slate-100 pt-4 lg:flex-row lg:items-center dark:border-slate-800">
                    <div class="flex flex-wrap gap-2.5">
                        @if ($order->status === 'pending_payment')
                            <a
                                href="{{ route('customer.orders.qris', ['order' => $order->id]) }}"
                                class="inline-flex min-h-11 items-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                            >
                                Bayar QRIS
                            </a>
                        @endif

                        @if (Route::has('customer.complaints.index'))
                            <a
                                href="{{ route('customer.complaints.index', ['order' => $order->id]) }}"
                                class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 text-sm font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Ajukan Pengaduan
                            </a>
                        @endif
                    </div>

                    @if ($order->status === 'pending_payment')
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <input
                                type="text"
                                wire:model="cancelReasons.{{ $order->id }}"
                                placeholder="Alasan batal (opsional)"
                                class="min-h-11 rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none dark:border-slate-600 dark:bg-slate-800 dark:text-white"
                            />
                            <button
                                type="button"
                                wire:click="cancelOrder({{ $order->id }})"
                                wire:loading.attr="disabled"
                                class="inline-flex min-h-11 items-center justify-center rounded-xl border border-red-300 bg-red-50 px-4 text-sm font-semibold text-red-700 transition hover:bg-red-100 disabled:opacity-50 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300 dark:hover:bg-red-900/50"
                            >
                                Batalkan Pesanan
                            </button>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm sm:p-10 dark:border-slate-800 dark:bg-slate-900">
                <x-empty-state
                    title="Belum ada pesanan"
                    description="Pesanan yang Anda buat melalui katalog koperasi akan tampil di sini."
                />
            </div>
        @endforelse
    </section>
</div>