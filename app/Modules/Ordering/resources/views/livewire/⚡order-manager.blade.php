<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN PESANAN ONLINE (`ordering::order-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis bagi Admin Koperasi dan Kasir untuk memproses pesanan
 *   online pelanggan secara real-time:
 *   1. Filter status cepat + pencarian nomor pesanan, nama, surel, atau telepon.
 *   2. Rincian barang serta snapshot tarif nasional (Subtotal, PPN %, Biaya).
 *   3. Tombol transisi status 1-ketukan (`paid -> processing -> ready -> completed`)
 *      yang otomatis mengirim notifikasi Email + in-app via `KoperasiOrderService`.
 *   4. Pembatalan khusus Admin Koperasi dengan pengembalian stok atomik & SOP Refund.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\KoperasiOrderService`.
 *   - Tabel DB       : `orders`, `order_items`, `customers` (bebas N+1).
 *   - Keamanan       : Otorisasi staf aktif & pemulihan `KoperasiContext` di `booted()`.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Models\Order;
use App\Models\User;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Modules\Ordering\Services\KoperasiOrderService;
use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $statusFilter = 'active';

    public string $search = '';

    // State form pembatalan pesanan khusus Admin Koperasi
    public ?int $cancellingOrderId = null;

    public string $cancellationReason = '';

    public function mount(int $koperasiId): void
    {
        $this->koperasiId = $koperasiId;
    }

    /**
     * Penjaga otorisasi staf koperasi aktif & pemulihan `KoperasiContext`.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless(
            $user instanceof User
            && $user->isActive()
            && in_array($user->role, ['admin_koperasi', 'kasir'], true)
            && (int) $user->koperasi_id === $this->koperasiId,
            403,
        );

        app(KoperasiContext::class)->set(Koperasi::query()->findOrFail($this->koperasiId));
    }

    #[Computed]
    public function isAdmin(): bool
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->isAdminKoperasi();
    }

    /**
     * Daftar pesanan online tenant aktif (otomatis terfilter `koperasi_id` oleh Global Scope).
     *
     * @return Collection<int, Order>
     */
    #[Computed]
    public function orders(): Collection
    {
        $keyword = trim($this->search);

        return Order::query()
            ->with(['customer:id,name,email,phone', 'items'])
            ->when($this->statusFilter === 'active', fn ($q) => $q->whereIn('status', ['paid', 'processing', 'ready']))
            ->when(
                in_array($this->statusFilter, ['pending_payment', 'paid', 'processing', 'ready', 'completed', 'cancelled'], true),
                fn ($q) => $q->where('status', $this->statusFilter),
            )
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $like = '%'.$keyword.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('order_number', 'like', $like)
                        ->orWhereHas('customer', fn ($c) => $c
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like));
                });
            })
            ->latest('id')
            ->limit(30)
            ->get();
    }

    /**
     * Memajukan status pesanan online 1 tahap sesuai state machine `KoperasiOrderService`.
     */
    public function advance(int $orderId, string $nextStatus): void
    {
        $this->resetErrorBag('orderAction');

        $order = Order::query()->findOrFail($orderId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        try {
            app(KoperasiOrderService::class)->advanceStatus($koperasi, $order, $actor, $nextStatus);
            unset($this->orders);
            session()->flash('status', "Pesanan {$order->order_number} diperbarui ke {$nextStatus}.");
        } catch (OrderingException $e) {
            $this->addError('orderAction', $e->getMessage());
        }
    }

    public function startCancel(int $orderId): void
    {
        abort_unless($this->isAdmin(), 403);

        $this->cancellingOrderId = $orderId;
        $this->cancellationReason = '';
        $this->resetErrorBag('orderAction');
    }

    public function abortCancel(): void
    {
        $this->reset(['cancellingOrderId', 'cancellationReason']);
    }

    /**
     * Menjalankan pembatalan pesanan oleh Admin Koperasi dengan pengembalian stok atomik.
     */
    public function confirmCancel(): void
    {
        abort_unless($this->isAdmin(), 403);

        if ($this->cancellingOrderId === null) {
            return;
        }

        $order = Order::query()->findOrFail($this->cancellingOrderId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $admin */
        $admin = Auth::guard('web')->user();

        try {
            app(KoperasiOrderService::class)->cancelByAdmin($koperasi, $order, $admin, $this->cancellationReason);
            $this->abortCancel();
            unset($this->orders);
            session()->flash('status', "Pesanan {$order->order_number} dibatalkan dan stok dikembalikan.");
        } catch (OrderingException $e) {
            $this->addError('orderAction', $e->getMessage());
        }
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
    $tabs = [
        'active' => 'Aktif',
        'pending_payment' => 'Belum Bayar',
        'paid' => 'Lunas',
        'processing' => 'Diproses',
        'ready' => 'Siap',
        'completed' => 'Selesai',
        'cancelled' => 'Batal',
        'all' => 'Semua',
    ];
@endphp

<div class="space-y-5">
    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('orderAction')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bar Filter Status & Pencarian --}}
    <section class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5">
            @foreach ($tabs as $key => $label)
                <button
                    type="button"
                    wire:click="$set('statusFilter', '{{ $key }}')"
                    @class([
                        'min-h-10 rounded-xl px-3.5 text-xs font-semibold transition',
                        'bg-brand-900 text-white shadow-2xs dark:bg-brand-500 dark:text-brand-950' => $statusFilter === $key,
                        'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' => $statusFilter !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="relative w-full sm:w-64">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari no. order / surel…"
                class="min-h-10 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-xs shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
            />
        </div>
    </section>

    {{-- Daftar Kartu Pesanan --}}
    <section class="space-y-3.5">
        @forelse ($this->orders as $order)
            @php
                [$badgeStatus, $statusLabel] = match ($order->status) {
                    'pending_payment' => ['pending', 'Belum Bayar'],
                    'paid' => ['active', 'Lunas'],
                    'processing' => ['pending', 'Diproses'],
                    'ready' => ['active', 'Siap Ambil'],
                    'completed' => ['active', 'Selesai'],
                    'cancelled' => ['inactive', 'Batal'],
                    default => ['default', strtoupper((string) $order->status)],
                };

                $nextAction = match ($order->status) {
                    'paid' => ['target' => 'processing', 'label' => 'Proses Pesanan'],
                    'processing' => ['target' => 'ready', 'label' => 'Siap Diambil'],
                    'ready' => ['target' => 'completed', 'label' => 'Selesaikan'],
                    default => null,
                };

                $itemsSubtotal = (int) $order->items->sum('subtotal');
                $hasTariffBreakdown = (int) $order->total_tax > 0 || (int) $order->total_fee > 0;
            @endphp

            <article wire:key="ord-{{ $order->id }}" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3.5 dark:border-slate-800">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-sm font-extrabold text-slate-900 dark:text-white">{{ $order->order_number }}</span>
                            <x-status-badge :status="$badgeStatus">{{ $statusLabel }}</x-status-badge>
                        </div>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            <strong class="text-slate-900 dark:text-white">{{ $order->customer?->name ?? 'Anggota' }}</strong>
                            @if ($order->customer?->email)
                                · <span class="font-mono text-[11px] text-slate-500">{{ $order->customer->email }}</span>
                            @endif
                            @if ($order->customer?->phone)
                                · <span class="font-mono text-[11px] text-slate-500">{{ $order->customer->phone }}</span>
                            @endif
                        </p>
                        <p class="mt-0.5 font-mono text-[11px] text-slate-400">
                            {{ optional($order->created_at)?->setTimezone($tz)->format('d/m/Y H:i') }} WIB
                        </p>
                    </div>

                    <div class="text-right">
                        <p class="text-[11px] font-medium text-slate-400">Total QRIS</p>
                        <p class="text-lg font-extrabold text-slate-900 tabular-nums dark:text-white">
                            Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                        </p>
                    </div>
                </div>

                {{-- Rincian Barang --}}
                <ul class="mt-3 space-y-1.5 text-xs text-slate-700 dark:text-slate-300">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-4">
                            <span>{{ (int) $item->quantity }}× {{ $item->product_name }}</span>
                            <span class="font-semibold tabular-nums">Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                        </li>
                    @endforeach
                </ul>

                {{-- Rincian Tarif Nasional (PPN & Biaya) --}}
                @if ($hasTariffBreakdown)
                    <div class="mt-3 space-y-1 border-t border-dashed border-slate-200 pt-2.5 text-[11px] text-slate-500 dark:border-slate-800">
                        <div class="flex justify-between">
                            <span>Subtotal</span>
                            <span class="tabular-nums">Rp {{ number_format($itemsSubtotal, 0, ',', '.') }}</span>
                        </div>
                        @if ((int) $order->total_tax > 0)
                            <div class="flex justify-between">
                                <span>PPN ({{ rtrim(rtrim(number_format((float) $order->tax_rate_snapshot, 2, '.', ''), '0'), '.') }}%)</span>
                                <span class="tabular-nums">Rp {{ number_format((int) $order->total_tax, 0, ',', '.') }}</span>
                            </div>
                        @endif
                        @if ((int) $order->total_fee > 0)
                            <div class="flex justify-between">
                                <span>Biaya Layanan</span>
                                <span class="tabular-nums">Rp {{ number_format((int) $order->total_fee, 0, ',', '.') }}</span>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($order->cancellation_reason)
                    <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-950/40 dark:text-red-300">
                        <strong>Alasan batal:</strong> {{ $order->cancellation_reason }}
                    </p>
                @endif

                {{-- Aksi Transisi Status / Form Pembatalan Admin --}}
                @if ($cancellingOrderId === $order->id && $this->isAdmin)
                    <form wire:submit="confirmCancel" class="mt-4 space-y-3 rounded-xl border border-red-200 bg-red-50/70 p-4 dark:border-red-900/60 dark:bg-red-950/30">
                        <p class="text-xs font-semibold text-red-700 dark:text-red-300">
                            Stok dikembalikan otomatis · SOP Refund Luar Sistem 1×24 jam.
                        </p>
                        <x-input
                            name="cancellationReason-{{ $order->id }}"
                            label="Alasan Pembatalan"
                            wire:model="cancellationReason"
                            placeholder="Stok fisik rusak saat pengepakan"
                            required
                        />
                        <div class="flex flex-wrap gap-2">
                            <x-button type="submit" variant="danger">Konfirmasi Batal</x-button>
                            <x-button type="button" variant="secondary" wire:click="abortCancel">Kembali</x-button>
                        </div>
                    </form>
                @elseif ($nextAction !== null || ($this->isAdmin && in_array($order->status, ['paid', 'processing'], true)))
                    <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3.5 dark:border-slate-800">
                        @if ($nextAction !== null)
                            <x-button type="button" wire:click="advance({{ $order->id }}, '{{ $nextAction['target'] }}')">
                                {{ $nextAction['label'] }} →
                            </x-button>
                        @endif

                        @if ($this->isAdmin && in_array($order->status, ['paid', 'processing'], true))
                            <x-button type="button" variant="soft-danger" wire:click="startCancel({{ $order->id }})">
                                Batalkan
                            </x-button>
                        @endif
                    </div>
                @endif
            </article>
        @empty
            <x-empty-state title="Tidak ada pesanan" description="Belum ada pesanan online pada filter status ini." />
        @endforelse
    </section>
</div>