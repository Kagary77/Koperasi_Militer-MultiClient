<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN PESANAN ONLINE (`ordering::order-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka operasional bagi Admin Koperasi dan Kasir untuk memproses
 *   pesanan online pelanggan secara real-time:
 *   1. Filter status cepat (`Perlu Diproses`, `Menunggu Bayar`, `Lunas`,
 *      `Diproses`, `Siap Diambil`, `Selesai`, `Dibatalkan`, `Semua`) serta
 *      pencarian nomor pesanan, nama, surel, atau nomor telepon pelanggan.
 *   2. Menampilkan rincian barang dan rincian tarif nasional (Subtotal, PPN %,
 *      Biaya Layanan/Platform, Total Tagihan) selaras dengan Portal Pelanggan.
 *   3. Tombol transisi status 1-ketukan (`paid -> processing -> ready -> completed`)
 *      yang otomatis mengirim notifikasi Email + in-app via `KoperasiOrderService`.
 *   4. Form pembatalan khusus Admin Koperasi (`paid`/`processing` -> `cancelled`)
 *      dengan pengembalian stok otomatis dan pesan SOP Refund 1x24 jam.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\KoperasiOrderService`.
 *   - Tabel DB       : `orders`, `order_items`, `customers` (bebas N+1 via eager loading).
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
     * Penjaga otorisasi staf koperasi aktif & pemulihan `KoperasiContext` di setiap siklus Livewire.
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
            session()->flash('status', "Status pesanan {$order->order_number} berhasil diperbarui menjadi {$nextStatus} (surel notifikasi terkirim).");
        } catch (OrderingException $e) {
            $this->addError('orderAction', $e->getMessage());
        }
    }

    /**
     * Membuka formulir pembatalan pesanan (khusus Admin Koperasi).
     */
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
            session()->flash('status', "Pesanan {$order->order_number} dibatalkan, stok dikembalikan, dan pelanggan telah diberi tahu via surel (SOP Refund 1×24 jam).");
        } catch (OrderingException $e) {
            $this->addError('orderAction', $e->getMessage());
        }
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
    $tabs = [
        'active' => 'Perlu Diproses',
        'pending_payment' => 'Menunggu Bayar',
        'paid' => 'Lunas',
        'processing' => 'Diproses',
        'ready' => 'Siap Diambil',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'all' => 'Semua',
    ];
@endphp

<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @error('orderAction')
        <div class="rounded-lg bg-red-100 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Filter Status & Pencarian --}}
    <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1.5">
                @foreach ($tabs as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('statusFilter', '{{ $key }}')"
                        @class([
                            'min-h-11 rounded-lg px-3 text-xs font-semibold transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $statusFilter === $key,
                            'border border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800' => $statusFilter !== $key,
                        ])
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nomor order, nama, atau surel…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm sm:w-72 dark:border-slate-600 dark:bg-slate-800"
            />
        </div>
    </section>

    {{-- Daftar Kartu Pesanan Online --}}
    <section class="space-y-4">
        @forelse ($this->orders as $order)
            @php
                $badgeStatus = match ($order->status) {
                    'paid', 'ready', 'completed' => 'active',
                    'processing', 'pending_payment' => 'pending',
                    'cancelled' => 'inactive',
                    default => 'default',
                };

                $nextAction = match ($order->status) {
                    'paid' => ['target' => 'processing', 'label' => 'Mulai Proses Pesanan'],
                    'processing' => ['target' => 'ready', 'label' => 'Tandai Siap Diambil'],
                    'ready' => ['target' => 'completed', 'label' => 'Selesaikan Pengambilan'],
                    default => null,
                };

                $itemsSubtotal = (int) $order->items->sum('subtotal');
                $hasTariffBreakdown = (int) $order->total_tax > 0 || (int) $order->total_fee > 0;
            @endphp

            <article wire:key="ord-{{ $order->id }}" class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-sm font-bold">{{ $order->order_number }}</span>
                            <x-status-badge :status="$badgeStatus">{{ strtoupper(str_replace('_', ' ', $order->status)) }}</x-status-badge>
                        </div>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            Pemesan: <strong>{{ $order->customer?->name ?? 'Anggota' }}</strong>
                            @if ($order->customer?->email)
                                · <span class="font-mono text-xs">{{ $order->customer->email }}</span>
                            @endif
                            @if ($order->customer?->phone)
                                · <span class="font-mono text-xs">{{ $order->customer->phone }}</span>
                            @endif
                        </p>
                        <p class="text-xs text-slate-500">
                            Dibuat {{ optional($order->created_at)?->setTimezone($tz)->format('d/m/Y H:i') }} WIB
                        </p>
                    </div>

                    <div class="text-right">
                        <p class="text-xs text-slate-500">Total Tagihan (QRIS)</p>
                        <p class="text-lg font-extrabold">Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}</p>
                    </div>
                </div>

                {{-- Rincian Item Pesanan --}}
                <ul class="mt-3 space-y-1 text-sm text-slate-700 dark:text-slate-300">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-4">
                            <span>{{ (int) $item->quantity }}× {{ $item->product_name }}</span>
                            <span class="font-medium">Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                        </li>
                    @endforeach
                </ul>

                {{-- Rincian PPN & Biaya Layanan Nasional (bila berlaku) --}}
                @if ($hasTariffBreakdown)
                    <div class="mt-3 space-y-1 border-t border-dashed border-slate-200 pt-2.5 text-xs text-slate-500 dark:border-slate-800">
                        <div class="flex justify-between">
                            <span>Subtotal Barang</span>
                            <span>Rp {{ number_format($itemsSubtotal, 0, ',', '.') }}</span>
                        </div>
                        @if ((int) $order->total_tax > 0)
                            <div class="flex justify-between">
                                <span>PPN ({{ rtrim(rtrim(number_format((float) $order->tax_rate_snapshot, 2, '.', ''), '0'), '.') }}%)</span>
                                <span>Rp {{ number_format((int) $order->total_tax, 0, ',', '.') }}</span>
                            </div>
                        @endif
                        @if ((int) $order->total_fee > 0)
                            <div class="flex justify-between">
                                <span>Biaya Layanan &amp; Platform</span>
                                <span>Rp {{ number_format((int) $order->total_fee, 0, ',', '.') }}</span>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($order->cancellation_reason)
                    <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-950/40 dark:text-red-300">
                        Alasan pembatalan: {{ $order->cancellation_reason }}
                    </p>
                @endif

                {{-- Aksi Pemenuhan atau Formulir Pembatalan Admin --}}
                @if ($cancellingOrderId === $order->id && $this->isAdmin)
                    <form wire:submit="confirmCancel" class="mt-4 space-y-3 rounded-lg border-2 border-red-400 bg-red-50 p-4 dark:border-red-800 dark:bg-red-950/30">
                        <p class="text-xs font-semibold text-red-800 dark:text-red-300">
                            Pembatalan akan mengembalikan stok secara otomatis dan memberitahu anggota melalui surel terkait SOP Refund Luar Sistem (SLA 1×24 jam).
                        </p>
                        <x-input
                            name="cancellationReason-{{ $order->id }}"
                            label="Alasan Pembatalan (Wajib)"
                            wire:model="cancellationReason"
                            placeholder="Mis. Stok fisik rusak saat pengepakan"
                            required
                        />
                        <div class="flex flex-wrap gap-2">
                            <x-button type="submit" variant="danger">Konfirmasi Batalkan Pesanan</x-button>
                            <x-button type="button" variant="secondary" wire:click="abortCancel">Kembali</x-button>
                        </div>
                    </form>
                @else
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($nextAction !== null)
                            <x-button
                                type="button"
                                wire:click="advance({{ $order->id }}, '{{ $nextAction['target'] }}')"
                            >
                                {{ $nextAction['label'] }}
                            </x-button>
                        @endif

                        @if ($this->isAdmin && in_array($order->status, ['paid', 'processing'], true))
                            <x-button
                                type="button"
                                variant="danger"
                                wire:click="startCancel({{ $order->id }})"
                            >
                                Batalkan Pesanan
                            </x-button>
                        @endif
                    </div>
                @endif
            </article>
        @empty
            <x-empty-state
                title="Tidak ada pesanan pada filter ini"
                description="Pesanan online yang masuk pada filter status ini akan tampil di sini."
            />
        @endforelse
    </section>
</div>