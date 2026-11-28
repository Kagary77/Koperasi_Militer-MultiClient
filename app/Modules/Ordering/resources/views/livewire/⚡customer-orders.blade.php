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

<div class="space-y-5">
    @if ($feedback)
        <div class="rounded-xl bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-900 dark:bg-emerald-900/40 dark:text-emerald-200" role="status">
            {{ $feedback }}
        </div>
    @endif

    @error('orders')
        <div class="rounded-xl bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <h1 class="text-lg font-extrabold">Riwayat Pesanan</h1>
            <p class="text-xs text-slate-500">Pantau status pesanan online, pembayaran QRIS, atau batalkan pesanan yang belum dibayar.</p>
        </div>

        <div class="w-full sm:w-56">
            <label for="statusFilter" class="sr-only">Filter Status</label>
            <select
                id="statusFilter"
                wire:model.live="statusFilter"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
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

    <section class="space-y-4">
        @forelse ($this->orders as $order)
            <article
                wire:key="order-row-{{ $order->id }}"
                class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3 dark:border-slate-800">
                    <div>
                        <p class="font-mono text-sm font-extrabold">{{ $order->order_number }}</p>
                        <p class="text-xs text-slate-500">
                            {{ $order->koperasi?->name }} • {{ $order->created_at?->setTimezone(config('app.display_timezone'))->format('d M Y H:i') }}
                        </p>
                    </div>

                    <div class="flex items-center gap-3">
                        <x-status-badge :status="$order->status">{{ str_replace('_', ' ', strtoupper($order->status)) }}</x-status-badge>
                        <span class="text-base font-extrabold">Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}</span>
                    </div>
                </div>

                <div class="mt-3 space-y-1 text-sm">
                    @foreach ($order->items as $item)
                        <div class="flex justify-between text-slate-700 dark:text-slate-300">
                            <span>{{ $item->product_name }} × {{ $item->quantity }}</span>
                            <span>Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                        </div>
                    @endforeach
                </div>

                @if ($order->status === 'cancelled' && $order->cancellation_reason)
                    <p class="mt-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        Alasan pembatalan: {{ $order->cancellation_reason }}
                    </p>
                @endif

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <div class="flex flex-wrap gap-2">
                        @if ($order->status === 'pending_payment')
                            <a
                                href="{{ route('customer.orders.qris', ['order' => $order->id]) }}"
                                class="inline-flex min-h-10 items-center rounded-lg bg-slate-900 px-3.5 text-xs font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900"
                            >
                                Bayar QRIS
                            </a>
                        @endif

                        <a
                            href="{{ route('customer.complaints.index', ['order_id' => $order->id]) }}"
                            class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-3.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                        >
                            Ajukan Pengaduan
                        </a>
                    </div>

                    @if ($order->status === 'pending_payment')
                        <div class="flex flex-wrap items-center gap-2">
                            <input
                                type="text"
                                wire:model="cancelReasons.{{ $order->id }}"
                                placeholder="Alasan pembatalan (opsional)…"
                                class="min-h-10 rounded-lg border border-slate-300 bg-white px-3 text-xs dark:border-slate-600 dark:bg-slate-800"
                            />
                            <button
                                type="button"
                                wire:click="cancelOrder({{ $order->id }})"
                                wire:loading.attr="disabled"
                                class="inline-flex min-h-10 items-center rounded-lg bg-red-600 px-3.5 text-xs font-semibold text-white hover:bg-red-700"
                            >
                                Batalkan Pesanan
                            </button>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
                <x-empty-state
                    title="Belum ada riwayat pesanan"
                    description="Pesanan yang Anda buat melalui katalog koperasi akan muncul di halaman ini."
                />
            </div>
        @endforelse
    </section>
</div>