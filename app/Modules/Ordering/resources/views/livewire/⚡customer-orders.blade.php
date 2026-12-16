<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: RIWAYAT PESANAN PELANGGAN (`ordering::customer-orders`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan riwayat pesanan online milik pelanggan lintas unit koperasi
 *   dengan pencarian nomor pesanan, filter status, dan paginasi.
 *
 * Korelasi:
 *   - Tabel & Model : `orders` (filter ketat `customer_id`, bebas N+1).
 *   - Navigasi      : `customer.orders.show`.
 * ============================================================================
 */

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $statusFilter = '';

    public string $search = '';

    public function booted(): void
    {
        $customer = Auth::guard('customer')->user();

        abort_unless(
            $customer instanceof Customer && $customer->isActive() && $customer->hasVerifiedEmail(),
            403,
        );
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** @return LengthAwarePaginator<int, Order> */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();
        $search = trim($this->search);

        return Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->with(['koperasi:id,name,slug'])
            ->withCount('items')
            ->when(
                in_array($this->statusFilter, ['pending_payment', 'paid', 'processing', 'ready', 'completed', 'cancelled'], true),
                fn ($q) => $q->where('status', $this->statusFilter),
            )
            ->when($search !== '', fn ($q) => $q->where('order_number', 'like', '%'.$search.'%'))
            ->latest('id')
            ->paginate(10);
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">Pesanan Saya</h1>
            <p class="mt-0.5 text-xs text-slate-500">Status pembayaran QRIS &amp; pengambilan loket</p>
        </div>

        <a
            href="{{ route('customer.landing') }}"
            class="inline-flex min-h-10 items-center rounded-xl bg-brand-900 px-4 text-xs font-bold text-white shadow-xs hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
        >
            + Belanja
        </a>
    </div>

    {{-- Pencarian & Filter Status --}}
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div class="relative">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nomor pesanan…"
                class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
            />
        </div>

        <select
            wire:model.live="statusFilter"
            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
        >
            <option value="">Semua Status</option>
            <option value="pending_payment">Belum Bayar</option>
            <option value="paid">Dibayar</option>
            <option value="processing">Disiapkan</option>
            <option value="ready">Siap Diambil</option>
            <option value="completed">Selesai</option>
            <option value="cancelled">Dibatalkan</option>
        </select>
    </section>

    {{-- Daftar Kartu Pesanan --}}
    <section class="space-y-3">
        @forelse ($this->orders as $order)
            @php
                [$badgeStatus, $statusText] = match ($order->status) {
                    'pending_payment' => ['pending', 'Belum Bayar'],
                    'paid' => ['active', 'Dibayar'],
                    'processing' => ['pending', 'Disiapkan'],
                    'ready' => ['active', 'Siap Ambil'],
                    'completed' => ['active', 'Selesai'],
                    'cancelled' => ['inactive', 'Batal'],
                    default => ['default', strtoupper((string) $order->status)],
                };
            @endphp

            <article
                wire:key="cust-order-{{ $order->id }}"
                class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs transition hover:border-brand-300 sm:flex-row sm:items-center dark:border-slate-800 dark:bg-slate-900 dark:hover:border-brand-700"
            >
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm font-extrabold text-slate-900 dark:text-white">{{ $order->order_number }}</span>
                        <x-status-badge :status="$badgeStatus">{{ $statusText }}</x-status-badge>
                    </div>

                    <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                        {{ $order->koperasi?->name ?? 'Unit Koperasi' }}
                    </p>

                    <p class="font-mono text-[11px] text-slate-400">
                        {{ optional($order->created_at)?->setTimezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y, H:i') }} WIB
                        · {{ (int) ($order->items_count ?? 0) }} item
                    </p>
                </div>

                <div class="flex items-center justify-between gap-4 sm:justify-end">
                    <div class="text-left sm:text-right">
                        <p class="text-[11px] text-slate-400">Total</p>
                        <p class="text-base font-extrabold text-slate-900 tabular-nums dark:text-white">
                            Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                        </p>
                    </div>

                    <a
                        href="{{ route('customer.orders.show', ['orderNumber' => $order->order_number]) }}"
                        @class([
                            'inline-flex min-h-10 items-center rounded-xl px-4 text-xs font-bold transition',
                            'bg-brand-900 text-white shadow-2xs hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950' => in_array($order->status, ['pending_payment', 'ready'], true),
                            'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200' => ! in_array($order->status, ['pending_payment', 'ready'], true),
                        ])
                    >
                        {{ $order->status === 'pending_payment' ? 'Bayar QRIS →' : 'Detail' }}
                    </a>
                </div>
            </article>
        @empty
            <x-empty-state title="Belum ada pesanan" description="Pesanan online Anda akan muncul di sini." />
        @endforelse
    </section>

    @if ($this->orders->hasPages())
        <div>
            {{ $this->orders->links() }}
        </div>
    @endif
</div>