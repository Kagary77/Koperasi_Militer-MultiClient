<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: PERSETUJUAN VOID & SOP REFUND POS (`pos::void-approvals`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis khusus Admin Koperasi untuk kontrol ganda pembatalan POS:
 *   1. Daftar `void_requested`: invoice, kasir, alasan pengajuan kasir (1 query
 *      terbatch dari `audit_logs` bebas N+1), item, dan aksi Setujui/Tolak.
 *   2. Daftar `voided`: pencatatan penyelesaian SOP Refund Luar Sistem 1x24 jam
 *      menuju status akhir `refunded`.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Pos\Services\PosVoidService`.
 *   - Tabel DB       : `sales`, `sale_items`, `audit_logs`.
 * ============================================================================
 */

use App\Models\AuditLog;
use App\Models\Koperasi;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Pos\Exceptions\PosException;
use App\Modules\Pos\Services\PosVoidService;
use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    /** @var array<int, string> */
    public array $notes = [];

    public function mount(int $koperasiId): void
    {
        $this->koperasiId = $koperasiId;
    }

    /**
     * Penjaga otorisasi khusus Admin Koperasi & pemulihan `KoperasiContext`.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless(
            $user instanceof User
            && $user->isAdminKoperasi()
            && (int) $user->koperasi_id === $this->koperasiId,
            403,
        );

        app(KoperasiContext::class)->set(Koperasi::query()->findOrFail($this->koperasiId));
    }

    /** @return Collection<int, Sale> */
    #[Computed]
    public function pendingVoids(): Collection
    {
        return Sale::query()
            ->with(['user:id,name', 'items'])
            ->where('status', 'void_requested')
            ->latest('updated_at')
            ->get();
    }

    /**
     * Peta [sale_id => alasan_void_kasir] dari `audit_logs` dalam 1 kueri terbatch (bebas N+1).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function voidRequestReasons(): array
    {
        $saleIds = $this->pendingVoids->pluck('id')->all();
        if ($saleIds === []) {
            return [];
        }

        return AuditLog::query()
            ->where('koperasi_id', $this->koperasiId)
            ->where('model_type', Sale::class)
            ->where('action', 'pos_void_requested')
            ->whereIn('model_id', $saleIds)
            ->latest('id')
            ->get(['model_id', 'new_values'])
            ->unique('model_id')
            ->mapWithKeys(function (AuditLog $log): array {
                $reason = is_array($log->new_values) ? trim((string) ($log->new_values['reason'] ?? '')) : '';

                return [(int) $log->model_id => $reason];
            })
            ->all();
    }

    /** @return Collection<int, Sale> */
    #[Computed]
    public function voidedSales(): Collection
    {
        return Sale::query()
            ->with(['user:id,name', 'items'])
            ->where('status', 'voided')
            ->latest('updated_at')
            ->limit(20)
            ->get();
    }

    public function approve(int $saleId): void
    {
        $this->resetErrorBag('voidReview');
        $sale = Sale::query()->findOrFail($saleId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $admin */
        $admin = Auth::guard('web')->user();

        try {
            app(PosVoidService::class)->approveVoid($koperasi, $sale, $admin, $this->notes[$saleId] ?? '');
            unset($this->notes[$saleId], $this->pendingVoids, $this->voidRequestReasons, $this->voidedSales);
            session()->flash('status', "Void {$sale->invoice_number} disetujui dan stok dikembalikan.");
        } catch (PosException $e) {
            $this->addError('voidReview', $e->getMessage());
        }
    }

    public function reject(int $saleId): void
    {
        $this->resetErrorBag('voidReview');
        $sale = Sale::query()->findOrFail($saleId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $admin */
        $admin = Auth::guard('web')->user();

        try {
            app(PosVoidService::class)->rejectVoid($koperasi, $sale, $admin, $this->notes[$saleId] ?? '');
            unset($this->notes[$saleId], $this->pendingVoids, $this->voidRequestReasons);
            session()->flash('status', "Void {$sale->invoice_number} ditolak.");
        } catch (PosException $e) {
            $this->addError('voidReview', $e->getMessage());
        }
    }

    public function markRefunded(int $saleId): void
    {
        $this->resetErrorBag('voidReview');
        $sale = Sale::query()->findOrFail($saleId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $admin */
        $admin = Auth::guard('web')->user();

        try {
            app(PosVoidService::class)->markRefunded($koperasi, $sale, $admin, $this->notes[$saleId] ?? '');
            unset($this->notes[$saleId], $this->voidedSales);
            session()->flash('status', "Transaksi {$sale->invoice_number} ditandai refunded.");
        } catch (PosException $e) {
            $this->addError('voidReview', $e->getMessage());
        }
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-6">
    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('voidReview')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bagian 1: Menunggu Keputusan Void --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Menunggu Persetujuan</h2>
            <span class="rounded-full bg-red-50 px-2.5 py-0.5 text-[11px] font-bold text-red-700 tabular-nums dark:bg-red-950/50 dark:text-red-300">
                {{ $this->pendingVoids->count() }}
            </span>
        </div>

        <div class="mt-4 space-y-4">
            @forelse ($this->pendingVoids as $sale)
                @php($requestReason = $this->voidRequestReasons[$sale->id] ?? '')
                <article wire:key="pending-void-{{ $sale->id }}" class="rounded-xl border border-slate-200/80 bg-canvas/60 p-4 dark:border-slate-800 dark:bg-slate-950/50">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <p class="font-mono text-sm font-bold text-slate-900 dark:text-white">{{ $sale->invoice_number }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ $sale->user?->name ?? '-' }} · {{ strtoupper((string) $sale->payment_method) }} · {{ optional($sale->created_at)?->setTimezone($tz)->format('d/m H:i') }} WIB
                            </p>
                        </div>
                        <p class="text-base font-extrabold text-slate-900 tabular-nums dark:text-white">
                            Rp {{ number_format((int) $sale->total_amount, 0, ',', '.') }}
                        </p>
                    </div>

                    @if ($requestReason !== '')
                        <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50/80 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-200">
                            <strong>Alasan:</strong> {{ $requestReason }}
                        </div>
                    @endif

                    <ul class="mt-3 space-y-1 border-t border-slate-200/70 pt-2.5 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-300">
                        @foreach ($sale->items as $item)
                            <li class="flex justify-between gap-3">
                                <span>{{ (int) $item->quantity }}× {{ $item->product_name }}</span>
                                <span class="font-semibold tabular-nums">Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-3">
                        <x-input
                            name="note-{{ $sale->id }}"
                            label="Catatan Admin (wajib jika menolak)"
                            wire:model="notes.{{ $sale->id }}"
                        />
                    </div>

                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-button
                            type="button"
                            variant="danger"
                            wire:click="approve({{ $sale->id }})"
                            wire:confirm="Setujui void {{ $sale->invoice_number }} dan kembalikan stok?"
                        >
                            Setujui &amp; Kembalikan Stok
                        </x-button>
                        <x-button type="button" variant="secondary" wire:click="reject({{ $sale->id }})">
                            Tolak
                        </x-button>
                    </div>
                </article>
            @empty
                <x-empty-state title="Tidak ada pengajuan void" />
            @endforelse
        </div>
    </section>

    {{-- Bagian 2: Menunggu Pencatatan SOP Refund Luar Sistem --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Menunggu Refund Manual</h2>
                <p class="text-[11px] text-slate-400">SOP Refund Luar Sistem 1×24 jam</p>
            </div>
            <span class="text-xs text-slate-400 tabular-nums">{{ $this->voidedSales->count() }}</span>
        </div>

        <div class="mt-4 space-y-3">
            @forelse ($this->voidedSales as $sale)
                <article wire:key="voided-{{ $sale->id }}" class="rounded-xl border border-slate-200/80 bg-canvas/60 p-4 dark:border-slate-800 dark:bg-slate-950/50">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <p class="font-mono text-sm font-bold text-slate-900 dark:text-white">{{ $sale->invoice_number }}</p>
                            <p class="text-xs text-slate-500">
                                {{ $sale->user?->name ?? '-' }} · {{ strtoupper((string) $sale->payment_method) }} · {{ optional($sale->updated_at)?->setTimezone($tz)->format('d/m H:i') }} WIB
                            </p>
                        </div>
                        <p class="font-extrabold text-slate-900 tabular-nums dark:text-white">
                            Rp {{ number_format((int) $sale->total_amount, 0, ',', '.') }}
                        </p>
                    </div>
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <div class="min-w-[16rem] flex-1">
                            <x-input
                                name="refund-{{ $sale->id }}"
                                label="Bukti Refund Manual"
                                wire:model="notes.{{ $sale->id }}"
                                placeholder="Tunai/transfer dikembalikan…"
                            />
                        </div>
                        <x-button type="button" wire:click="markRefunded({{ $sale->id }})">Tandai Selesai</x-button>
                    </div>
                </article>
            @empty
                <p class="py-6 text-center text-xs text-slate-400">Tidak ada transaksi menunggu refund.</p>
            @endforelse
        </div>
    </section>
</div>