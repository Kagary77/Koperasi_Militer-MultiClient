<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: RIWAYAT PESANAN PELANGGAN (`ordering::customer-orders`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan seluruh riwayat pesanan online milik pelanggan yang sedang login
 *   lintas seluruh unit koperasi, dilengkapi filter status, pencarian nomor
 *   pesanan, dan paginasi.
 *
 * Korelasi:
 *   - Tabel & Model : `orders` (tanpa global scope koperasi, difilter ketat `customer_id`),
 *                     relasi `koperasi` & `items` (bebas N+1 via eager loading).
 *   - Navigasi      : Setiap kartu pesanan mengarah ke `customer.orders.show`.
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

    /**
     * Daftar pesanan milik pelanggan saat ini (terurut terbaru, bebas N+1).
     *
     * @return LengthAwarePaginator<int, Order>
     */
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
            <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white">Pesanan Saya</h1>
            <p class="mt-0.5 text-sm text-slate-500">Pantau status pembayaran QRIS dan kesiapan pengambilan pesanan Anda di loket koperasi.</p>
        </div>

        <a
            href="{{ route('customer.landing') }}"
            class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-4 text-xs font-bold text-white hover:bg-slate-800 dark:bg-white dark:text-slate-900"
        >
            + Belanja Lagi
        </a>
    </div>

    {{-- Filter Status & Pencarian Nomor Pesanan --}}
    <section class="grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900">
        <input
            type="search"
            wire:model.live.debounce.300ms="search"
            placeholder="Cari nomor pesanan (mis. ORD-...)…"
            class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
        />

        <select
            wire:model.live="statusFilter"
            class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
        >
            <option value="">Semua Status Pesanan</option>
            <option value="pending_payment">Menunggu Pembayaran QRIS</option>
            <option value="paid">Sudah Dibayar</option>
            <option value="processing">Sedang Disiapkan</option>
            <option value="ready">Siap Diambil di Loket</option>
            <option value="completed">Selesai</option>
            <option value="cancelled">Dibatalkan</option>
        </select>
    </section>

    {{-- Daftar Kartu Pesanan --}}
    <section class="space-y-3">
        @forelse ($this->orders as $order)
            @php
                [$badgeStatus, $statusText] = match ($order->status) {
                    'pending_payment' => ['pending', 'MENUNGGU BAYAR'],
                    'paid' => ['active', 'DIBAYAR'],
                    'processing' => ['pending', 'DISIAPKAN'],
                    'ready' => ['active', 'SIAP DIAMBIL'],
                    'completed' => ['active', 'SELESAI'],
                    'cancelled' => ['inactive', 'DIBATALKAN'],
                    default => ['default', strtoupper((string) $order->status)],
                };
            @endphp

            <article
                wire:key="cust-order-{{ $order->id }}"
                class="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 sm:flex-row sm:items-center dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
            >
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm font-extrabold text-slate-900 dark:text-white">{{ $order->order_number }}</span>
                        <x-status-badge :status="$badgeStatus">{{ $statusText }}</x-status-badge>
                    </div>

                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">
                        {{ $order->koperasi?->name ?? 'Unit Koperasi' }}
                    </p>

                    <p class="font-mono text-xs text-slate-500">
                        {{ optional($order->created_at)?->setTimezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y, H:i') }} WIB
                        · {{ (int) ($order->items_count ?? 0) }} jenis barang
                    </p>
                </div>

                <div class="flex items-center justify-between gap-4 sm:justify-end">
                    <div class="text-left sm:text-right">
                        <p class="text-xs text-slate-500">Total Bayar</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white">
                            Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                        </p>
                    </div>

                    <a
                        href="{{ route('customer.orders.show', ['orderNumber' => $order->order_number]) }}"
                        @class([
                            'inline-flex min-h-11 items-center rounded-lg px-4 text-xs font-bold transition',
                            'bg-slate-900 text-white hover:bg-slate-800 dark:bg-white dark:text-slate-900' => $order->status === 'pending_payment' || $order->status === 'ready',
                            'border border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800' => ! in_array($order->status, ['pending_payment', 'ready'], true),
                        ])
                    >
                        {{ $order->status === 'pending_payment' ? 'Bayar QRIS →' : 'Lihat Detail' }}
                    </a>
                </div>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
                <x-empty-state
                    title="Belum ada pesanan"
                    description="Anda belum memiliki pesanan online yang cocok dengan filter saat ini."
                />
            </div>
        @endforelse
    </section>

    @if ($this->orders->hasPages())
        <div>
            {{ $this->orders->links() }}
        </div>
    @endif
</div>