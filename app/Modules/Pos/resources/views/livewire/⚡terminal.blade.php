<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: TERMINAL POS & SHIFT KASIR (`pos::terminal`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka layar sentuh operasional kasir koperasi (Modern Tactical Minimalist):
 *   1. Buka/tutup shift kasir beserta rekap selisih kas fisik.
 *   2. Pemindaian barcode / pemilihan produk cepat dan pengelolaan keranjang POS.
 *   3. Pembayaran Tunai (potong stok instan) & QRIS Dinamis Xendit (polling
 *      status real-time + simulasi resmi Xendit Sandbox untuk pengembangan).
 *   4. Pengajuan Void transaksi oleh kasir untuk ditinjau Admin Koperasi.
 *
 * Korelasi:
 *   - Layanan POS        : `CashierShiftService`, `PosService`, `PosVoidService`.
 *   - Layanan Pembayaran : `PaymentService` (Xendit QR Codes API), `QrisImage` (SVG).
 *   - Isolasi Tenant     : `KoperasiContext` + verifikasi peran/tenant di `booted()`.
 * ============================================================================
 */

use App\Models\CashierShift;
use App\Models\Koperasi;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\QrisImage;
use App\Modules\Pos\Exceptions\PosException;
use App\Modules\Pos\Services\CashierShiftService;
use App\Modules\Pos\Services\PosService;
use App\Modules\Pos\Services\PosVoidService;
use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $koperasiSlug = '';

    // ------------------------------------------------------------------------
    // State Shift Kasir
    // ------------------------------------------------------------------------
    public int $openingBalance = 0;

    public bool $showCloseShift = false;

    public int $actualCash = 0;

    /** @var array{opening: int, expected: int, actual: int, difference: int}|null */
    public ?array $closedSummary = null;

    // ------------------------------------------------------------------------
    // State Keranjang & Pencarian POS: [product_id => quantity]
    // ------------------------------------------------------------------------
    /** @var array<int, int> */
    public array $cart = [];

    public string $barcodeInput = '';

    public string $search = '';

    // ------------------------------------------------------------------------
    // State Pembayaran Tunai & QRIS Xendit
    // ------------------------------------------------------------------------
    public string $paymentMethod = 'cash';

    public int $amountPaid = 0;

    public ?int $lastSaleId = null;

    public ?int $activeQrisPaymentId = null;

    // ------------------------------------------------------------------------
    // State Pengajuan Void oleh Kasir
    // ------------------------------------------------------------------------
    public ?int $voidingSaleId = null;

    public string $voidReason = '';

    public function mount(int $koperasiId, string $koperasiSlug): void
    {
        $this->koperasiId = $koperasiId;
        $this->koperasiSlug = $koperasiSlug;
    }

    /**
     * Penjaga otorisasi dan konteks tenant pada setiap siklus permintaan Livewire.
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
    public function activeShift(): ?CashierShift
    {
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $user */
        $user = Auth::guard('web')->user();

        return app(CashierShiftService::class)->activeShift($koperasi, $user);
    }

    /** @return Collection<int, Product> */
    #[Computed]
    public function products(): Collection
    {
        return Product::query()
            ->sellable()
            ->with('unit:id,name')
            ->when($this->search !== '', function ($query): void {
                $like = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('barcode', 'like', $like));
            })
            ->orderBy('name')
            ->limit(24)
            ->get();
    }

    /** @return list<array{product: Product, quantity: int, subtotal: int}> */
    #[Computed]
    public function cartLines(): array
    {
        if ($this->cart === []) {
            return [];
        }

        $products = Product::query()
            ->with('unit:id,name')
            ->whereIn('id', array_keys($this->cart))
            ->get()
            ->keyBy('id');

        $lines = [];
        foreach ($this->cart as $productId => $qty) {
            /** @var Product|null $product */
            $product = $products->get($productId);
            if ($product === null || $qty < 1) {
                continue;
            }

            $lines[] = [
                'product' => $product,
                'quantity' => $qty,
                'subtotal' => (int) $product->price * $qty,
            ];
        }

        return $lines;
    }

    #[Computed]
    public function cartTotal(): int
    {
        return array_sum(array_column($this->cartLines, 'subtotal'));
    }

    /** @return Collection<int, Sale> */
    #[Computed]
    public function shiftSales(): Collection
    {
        $shift = $this->activeShift;
        if ($shift === null) {
            return new Collection;
        }

        return Sale::query()
            ->with('items')
            ->where('shift_id', $shift->id)
            ->latest('id')
            ->limit(15)
            ->get();
    }

    #[Computed]
    public function lastSale(): ?Sale
    {
        if ($this->lastSaleId === null) {
            return null;
        }

        return Sale::query()->with('items')->find($this->lastSaleId);
    }

    #[Computed]
    public function activeQrisPayment(): ?Payment
    {
        if ($this->activeQrisPaymentId === null) {
            return null;
        }

        return Payment::query()
            ->where('koperasi_id', $this->koperasiId)
            ->with('sale')
            ->find($this->activeQrisPaymentId);
    }

    #[Computed]
    public function activeQrisSvg(): ?string
    {
        $payment = $this->activeQrisPayment;
        if ($payment === null || ! $payment->qris_payload) {
            return null;
        }

        return app(QrisImage::class)->svg((string) $payment->qris_payload, 210);
    }

    /**
     * Tombol simulasi Xendit Sandbox hanya muncul pada lingkungan local/testing
     * dan jika kunci API koperasi (atau default .env) adalah kunci Xendit Sandbox (`xnd_development_*`).
     */
    #[Computed]
    public function canSimulateSandboxQris(): bool
    {
        $koperasi = app(KoperasiContext::class)->koperasi();

        return app()->environment(['local', 'testing'])
            && app(PaymentService::class)->isSandboxFor($koperasi);
    }

    public function openShift(): void
    {
        $this->validate([
            'openingBalance' => ['required', 'integer', 'min:0'],
        ], [], ['openingBalance' => 'modal awal']);

        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $user */
        $user = Auth::guard('web')->user();

        try {
            app(CashierShiftService::class)->open($koperasi, $user, $this->openingBalance);
            $this->closedSummary = null;
            $this->openingBalance = 0;
            unset($this->activeShift);
            session()->flash('status', 'Shift kasir berhasil dibuka.');
        } catch (PosException $e) {
            $this->addError('pos', $e->getMessage());
        }
    }

    public function closeShift(): void
    {
        $this->validate([
            'actualCash' => ['required', 'integer', 'min:0'],
        ], [], ['actualCash' => 'kas fisik']);

        $shift = $this->activeShift;
        if ($shift === null) {
            return;
        }

        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $user */
        $user = Auth::guard('web')->user();

        try {
            $closed = app(CashierShiftService::class)->close($koperasi, $shift, $user, $this->actualCash);
            $this->closedSummary = [
                'opening' => (int) $closed->opening_balance,
                'expected' => (int) $closed->expected_cash,
                'actual' => (int) $closed->actual_cash,
                'difference' => (int) $closed->difference,
            ];
            $this->reset(['showCloseShift', 'actualCash', 'cart', 'amountPaid', 'lastSaleId', 'activeQrisPaymentId']);
            unset($this->activeShift, $this->shiftSales, $this->activeQrisPayment);
            session()->flash('status', 'Shift kasir ditutup. Rekap kas tercatat.');
        } catch (PosException $e) {
            $this->addError('pos', $e->getMessage());
        }
    }

    public function scanBarcode(): void
    {
        $code = trim($this->barcodeInput);
        $this->barcodeInput = '';

        if ($code === '') {
            return;
        }

        $product = Product::query()->sellable()->where('barcode', $code)->first();

        if ($product === null) {
            $this->addError('pos', "Produk dengan barcode \"{$code}\" tidak ditemukan atau sedang habis.");

            return;
        }

        $this->addToCart((int) $product->id);
    }

    public function addToCart(int $productId): void
    {
        $this->resetErrorBag('pos');

        $product = Product::query()->sellable()->find($productId);
        if ($product === null) {
            $this->addError('pos', 'Produk tidak tersedia atau stok habis.');

            return;
        }

        $currentQty = $this->cart[$productId] ?? 0;
        if ($currentQty + 1 > (int) $product->stock) {
            $this->addError('pos', "Stok produk \"{$product->name}\" hanya tersisa {$product->stock}.");

            return;
        }

        $this->cart[$productId] = $currentQty + 1;
        unset($this->cartLines, $this->cartTotal);

        if ($this->paymentMethod === 'cash') {
            $this->amountPaid = $this->cartTotal;
        }
    }

    public function updateQty(int $productId, int $delta): void
    {
        if (! isset($this->cart[$productId])) {
            return;
        }

        $next = $this->cart[$productId] + $delta;

        if ($next <= 0) {
            unset($this->cart[$productId]);
        } else {
            $product = Product::query()->find($productId);
            if ($product === null || $next > (int) $product->stock) {
                $this->addError('pos', 'Jumlah melebihi stok tersedia.');

                return;
            }
            $this->cart[$productId] = $next;
        }

        unset($this->cartLines, $this->cartTotal);

        if ($this->paymentMethod === 'cash') {
            $this->amountPaid = $this->cartTotal;
        }
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->amountPaid = 0;
        unset($this->cartLines, $this->cartTotal);
    }

    public function setExactCash(): void
    {
        $this->paymentMethod = 'cash';
        $this->amountPaid = $this->cartTotal;
    }

    /**
     * Memproses transaksi POS Tunai maupun QRIS Dinamis Xendit.
     */
    public function checkout(): void
    {
        $this->resetErrorBag('pos');

        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $user */
        $user = Auth::guard('web')->user();

        try {
            $sale = app(PosService::class)->checkout(
                koperasi: $koperasi,
                cashier: $user,
                items: $this->cart,
                paymentMethod: $this->paymentMethod,
                amountPaid: $this->paymentMethod === 'cash' ? $this->amountPaid : 0,
            );

            $this->lastSaleId = $sale->id;
            $this->cart = [];
            $this->amountPaid = 0;

            if ($sale->payment_method === 'qris') {
                $payment = app(PaymentService::class)->initiateForSale($sale);
                $this->activeQrisPaymentId = $payment->id;
                unset($this->activeQrisPayment, $this->activeQrisSvg);
                session()->flash('status', "QRIS dinamis Xendit {$sale->invoice_number} siap dipindai pembeli.");
            } else {
                $this->activeQrisPaymentId = null;
                session()->flash(
                    'status',
                    "Transaksi {$sale->invoice_number} lunas (Tunai). Kembalian: Rp ".number_format((int) $sale->change_amount, 0, ',', '.'),
                );
            }

            unset($this->cartLines, $this->cartTotal, $this->products, $this->shiftSales, $this->lastSale);
        } catch (PosException|PaymentException $e) {
            $this->addError('pos', $e->getMessage());
        }
    }

    /**
     * Menyegarkan status QRIS dari database sekaligus sinkronisasi langsung ke API Xendit.
     */
    public function refreshQrisStatus(): void
    {
        $payment = $this->activeQrisPayment;
        if ($payment === null) {
            return;
        }

        $fresh = app(PaymentService::class)->syncStatus($payment);
        unset($this->activeQrisPayment, $this->activeQrisSvg, $this->shiftSales, $this->products, $this->lastSale);

        if ($fresh->isSettled()) {
            $this->activeQrisPaymentId = null;
            session()->flash('status', "Pembayaran QRIS {$fresh->sale?->invoice_number} lunas dan stok telah diperbarui.");
        }
    }

    /**
     * Menjalankan simulasi pembayaran QRIS resmi melalui API Xendit Sandbox.
     */
    public function simulateSandboxQrisSettlement(): void
    {
        abort_unless($this->canSimulateSandboxQris, 403);
        $this->resetErrorBag('pos');

        $payment = $this->activeQrisPayment;
        if ($payment === null || $payment->status !== 'pending') {
            return;
        }

        try {
            $settled = app(PaymentService::class)->simulateSandboxPayment($payment);
            unset($this->activeQrisPayment, $this->activeQrisSvg, $this->shiftSales, $this->products, $this->lastSale);

            if ($settled->isSettled()) {
                $this->activeQrisPaymentId = null;
                session()->flash('status', "Simulasi Xendit Sandbox berhasil: {$settled->sale?->invoice_number} lunas dan stok telah dipotong.");
            }
        } catch (PaymentException $e) {
            $this->addError('pos', $e->getMessage());
        }
    }

    public function dismissQrisPanel(): void
    {
        $this->activeQrisPaymentId = null;
        unset($this->activeQrisPayment, $this->activeQrisSvg);
    }

    public function startVoid(int $saleId): void
    {
        $this->voidingSaleId = $saleId;
        $this->voidReason = '';
        $this->resetErrorBag('void');
    }

    public function cancelVoid(): void
    {
        $this->reset(['voidingSaleId', 'voidReason']);
    }

    public function submitVoidRequest(): void
    {
        if ($this->voidingSaleId === null) {
            return;
        }

        $sale = Sale::query()->findOrFail($this->voidingSaleId);
        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $user */
        $user = Auth::guard('web')->user();

        try {
            app(PosVoidService::class)->requestVoid($koperasi, $sale, $user, $this->voidReason);
            $this->cancelVoid();
            unset($this->shiftSales);
            session()->flash('status', "Pengajuan void untuk {$sale->invoice_number} dikirim ke Admin Koperasi.");
        } catch (PosException $e) {
            $this->addError('void', $e->getMessage());
        }
    }
};
?>

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
@endphp

<div class="space-y-5">
    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('pos')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Rekap Penutupan Shift --}}
    @if ($closedSummary !== null)
        <section class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 dark:border-emerald-900/60 dark:bg-emerald-950/30" data-test="shift-summary">
            <p class="text-xs font-bold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">Rekap Penutupan Shift</p>
            <dl class="mt-3 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                <div>
                    <dt class="text-[11px] font-medium text-slate-500">Modal Awal</dt>
                    <dd class="mt-0.5 font-bold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($closedSummary['opening'], 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-medium text-slate-500">Kas Sistem</dt>
                    <dd class="mt-0.5 font-bold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($closedSummary['expected'], 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-medium text-slate-500">Kas Fisik</dt>
                    <dd class="mt-0.5 font-bold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format($closedSummary['actual'], 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-medium text-slate-500">Selisih</dt>
                    <dd class="mt-0.5 font-extrabold tabular-nums {{ $closedSummary['difference'] < 0 ? 'text-red-600' : 'text-emerald-700 dark:text-emerald-400' }}">
                        {{ $closedSummary['difference'] >= 0 ? '+' : '-' }}Rp {{ number_format(abs($closedSummary['difference']), 0, ',', '.') }}
                    </dd>
                </div>
            </dl>
        </section>
    @endif

    @if ($this->activeShift === null)
        {{-- Kartu Buka Shift Kasir --}}
        <section class="mx-auto max-w-md rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center gap-3">
                <span class="flex size-10 items-center justify-center rounded-xl bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                    </svg>
                </span>
                <div>
                    <h1 class="text-base font-bold text-slate-900 dark:text-white">Buka Shift Kasir</h1>
                    <p class="text-xs text-slate-500">Masukkan modal awal laci tunai</p>
                </div>
            </div>

            <form wire:submit="openShift" class="mt-5 space-y-4">
                <div>
                    <x-input name="openingBalance" label="Modal Awal (Rp)" type="number" min="0" wire:model="openingBalance" required />
                    @error('openingBalance') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <x-button type="submit" class="w-full">Buka Shift</x-button>
            </form>
        </section>
    @else
        {{-- Bilah Status Shift Aktif --}}
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white px-4 py-3 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <x-status-badge status="active">Shift Aktif</x-status-badge>
                <span class="font-mono text-slate-500 tabular-nums">
                    Mulai {{ $this->activeShift->start_time->setTimezone($tz)->format('H:i') }} WIB
                </span>
                <span class="text-slate-300 dark:text-slate-700">|</span>
                <span class="text-slate-600 tabular-nums dark:text-slate-300">
                    Modal: <strong class="text-slate-900 dark:text-white">Rp {{ number_format((int) $this->activeShift->opening_balance, 0, ',', '.') }}</strong>
                </span>
            </div>

            <x-button
                type="button"
                :variant="$showCloseShift ? 'secondary' : 'soft-danger'"
                wire:click="$toggle('showCloseShift')"
                class="min-h-9 px-3.5 text-xs"
            >
                {{ $showCloseShift ? 'Batal' : 'Tutup Shift' }}
            </x-button>
        </section>

        {{-- Panel Penutupan Shift --}}
        @if ($showCloseShift)
            <section class="rounded-2xl border border-red-200 bg-white p-5 shadow-xs dark:border-red-900/60 dark:bg-slate-900">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tutup Shift &amp; Hitung Kas Fisik</h2>
                <form wire:submit="closeShift" class="mt-3 flex flex-wrap items-end gap-3">
                    <div class="min-w-[14rem] flex-1">
                        <x-input name="actualCash" label="Total Uang Fisik di Laci (Rp)" type="number" min="0" wire:model="actualCash" required />
                        @error('actualCash') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <x-button type="submit" variant="danger">Konfirmasi Tutup Shift</x-button>
                </form>
            </section>
        @endif

        {{-- Panel QRIS Dinamis Xendit Aktif --}}
        @if ($this->activeQrisPayment)
            <section
                wire:poll.5s="refreshQrisStatus"
                data-test="pos-qris-panel"
                class="flex flex-col items-center gap-5 rounded-2xl border-2 border-brand-900 bg-white p-5 text-center shadow-xs sm:flex-row sm:text-left dark:border-brand-500 dark:bg-slate-900"
            >
                <div class="shrink-0 rounded-2xl border border-slate-200 bg-white p-3">
                    {!! $this->activeQrisSvg !!}
                </div>
                <div class="flex-1 space-y-2">
                    <div class="flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                        <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-bold text-brand-900 dark:bg-brand-900/40 dark:text-brand-300">
                            QRIS Xendit
                        </span>
                        <x-status-badge status="pending">{{ strtoupper((string) $this->activeQrisPayment->status) }}</x-status-badge>
                    </div>
                    <p class="text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white">
                        Rp {{ number_format((int) $this->activeQrisPayment->amount, 0, ',', '.') }}
                    </p>
                    <p class="font-mono text-xs text-slate-500">
                        {{ $this->activeQrisPayment->sale?->invoice_number }} · s.d. {{ $this->activeQrisPayment->expired_at->setTimezone($tz)->format('H:i:s') }} WIB
                    </p>
                    <div class="flex flex-wrap justify-center gap-2 pt-2 sm:justify-start">
                        <x-button type="button" variant="secondary" wire:click="refreshQrisStatus">Cek Status</x-button>
                        @if ($this->canSimulateSandboxQris && $this->activeQrisPayment->status === 'pending')
                            <x-button type="button" wire:click="simulateSandboxQrisSettlement">Simulasi Bayar Sandbox</x-button>
                        @endif
                        <x-button type="button" variant="ghost" wire:click="dismissQrisPanel">Tutup</x-button>
                    </div>
                </div>
            </section>
        @endif

        {{-- Banner Transaksi Terakhir + Cetak Struk --}}
        @if ($this->lastSale)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-xs dark:border-emerald-900/60 dark:bg-emerald-950/30">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $this->lastSale->invoice_number }}</span>
                    <span class="text-slate-400">·</span>
                    <span class="font-bold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format((int) $this->lastSale->total_amount, 0, ',', '.') }}</span>
                    <x-status-badge status="active">{{ strtoupper((string) $this->lastSale->status) }}</x-status-badge>
                </div>
                <a
                    href="{{ route('koperasi.pos.receipt', ['koperasi' => $koperasiSlug, 'sale' => $this->lastSale->id]) }}"
                    target="_blank"
                    class="inline-flex min-h-9 items-center rounded-lg bg-brand-900 px-3.5 text-xs font-semibold text-white transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                >
                    Cetak Struk ↗
                </a>
            </div>
        @endif

        {{-- Grid Terminal POS Utama (7 Kiri Katalog + 5 Kanan Keranjang) --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Katalog Cepat & Pemindai Barcode --}}
            <section class="space-y-4 lg:col-span-7">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <form wire:submit="scanBarcode" class="flex gap-2">
                        <input
                            type="text"
                            wire:model="barcodeInput"
                            placeholder="Scan barcode + Enter…"
                            autofocus
                            class="min-h-11 flex-1 rounded-xl border border-brand-700 bg-white px-3.5 font-mono text-sm text-slate-900 shadow-2xs focus:outline-none focus:ring-2 focus:ring-brand-900/15 dark:border-brand-500 dark:bg-slate-900 dark:text-slate-100"
                        />
                        <x-button type="submit" class="px-3.5">Scan</x-button>
                    </form>

                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                        </svg>
                        <input
                            type="search"
                            wire:model.live.debounce.250ms="search"
                            placeholder="Cari produk…"
                            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @forelse ($this->products as $product)
                        @php($inPosQty = $cart[$product->id] ?? 0)
                        <button
                            type="button"
                            wire:key="pos-prod-{{ $product->id }}"
                            wire:click="addToCart({{ $product->id }})"
                            @class([
                                'relative flex min-h-24 flex-col justify-between rounded-2xl border bg-white p-3.5 text-left shadow-2xs transition active:scale-[0.98] dark:bg-slate-900',
                                'border-brand-700 ring-1 ring-brand-700/20 dark:border-brand-500' => $inPosQty > 0,
                                'border-slate-200/80 hover:border-brand-400 dark:border-slate-800 dark:hover:border-brand-700' => $inPosQty === 0,
                            ])
                        >
                            @if ($inPosQty > 0)
                                <span class="absolute right-2.5 top-2.5 flex size-5 items-center justify-center rounded-full bg-brand-900 text-[10px] font-bold text-white tabular-nums dark:bg-brand-500 dark:text-brand-950">
                                    {{ $inPosQty }}
                                </span>
                            @endif

                            <div class="pe-5">
                                <p class="line-clamp-2 text-xs font-bold text-slate-900 dark:text-white">{{ $product->name }}</p>
                                <p class="mt-1 text-[11px] tabular-nums {{ $product->stock <= 5 ? 'font-semibold text-amber-600' : 'text-slate-400' }}">
                                    Stok {{ $product->stock }} {{ $product->unit?->name }}
                                </p>
                            </div>
                            <p class="mt-3 text-sm font-extrabold text-brand-900 tabular-nums dark:text-brand-400">
                                Rp {{ number_format((int) $product->price, 0, ',', '.') }}
                            </p>
                        </button>
                    @empty
                        <div class="col-span-full">
                            <x-empty-state title="Produk tidak ditemukan" />
                        </div>
                    @endforelse
                </div>
            </section>

            {{-- Keranjang Belanja & Panel Bayar --}}
            <section class="flex flex-col rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs lg:col-span-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 dark:border-slate-800">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Keranjang</h2>
                    @if ($cart !== [])
                        <button type="button" wire:click="clearCart" class="text-xs font-semibold text-red-600 hover:underline">Kosongkan</button>
                    @endif
                </div>

                <div class="mt-3 flex-1 space-y-2">
                    @forelse ($this->cartLines as $line)
                        <div wire:key="cart-{{ $line['product']->id }}" class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 bg-canvas/80 px-3 py-2.5 dark:border-slate-800 dark:bg-slate-950/60">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-bold text-slate-900 dark:text-white">{{ $line['product']->name }}</p>
                                <p class="text-[11px] text-slate-400 tabular-nums">Rp {{ number_format((int) $line['product']->price, 0, ',', '.') }} × {{ $line['quantity'] }}</p>
                            </div>
                            <div class="flex items-center gap-1">
                                <button type="button" wire:click="updateQty({{ $line['product']->id }}, -1)" class="size-8 rounded-lg border border-slate-200 bg-white text-sm font-bold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900">−</button>
                                <span class="w-7 text-center text-xs font-bold tabular-nums">{{ $line['quantity'] }}</span>
                                <button type="button" wire:click="updateQty({{ $line['product']->id }}, 1)" class="size-8 rounded-lg border border-slate-200 bg-white text-sm font-bold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900">+</button>
                            </div>
                            <p class="w-20 text-right text-xs font-extrabold text-slate-900 tabular-nums dark:text-white">
                                Rp {{ number_format($line['subtotal'], 0, ',', '.') }}
                            </p>
                        </div>
                    @empty
                        <p class="py-10 text-center text-xs text-slate-400">Scan barcode atau pilih produk di sebelah kiri.</p>
                    @endforelse
                </div>

                <div class="mt-4 space-y-4 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <div class="flex items-baseline justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total</span>
                        <span class="text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white" data-test="pos-total">
                            Rp {{ number_format($this->cartTotal, 0, ',', '.') }}
                        </span>
                    </div>

                    {{-- Segmented Payment Method --}}
                    <div class="grid grid-cols-2 gap-1.5 rounded-xl bg-canvas p-1 dark:bg-slate-950">
                        <button
                            type="button"
                            wire:click="$set('paymentMethod', 'cash')"
                            @class([
                                'min-h-10 rounded-lg text-xs font-bold transition',
                                'bg-brand-900 text-white shadow-2xs dark:bg-brand-500 dark:text-brand-950' => $paymentMethod === 'cash',
                                'text-slate-600 hover:text-slate-900 dark:text-slate-400' => $paymentMethod !== 'cash',
                            ])
                        >
                            Tunai
                        </button>
                        <button
                            type="button"
                            wire:click="$set('paymentMethod', 'qris')"
                            @class([
                                'min-h-10 rounded-lg text-xs font-bold transition',
                                'bg-brand-900 text-white shadow-2xs dark:bg-brand-500 dark:text-brand-950' => $paymentMethod === 'qris',
                                'text-slate-600 hover:text-slate-900 dark:text-slate-400' => $paymentMethod !== 'qris',
                            ])
                        >
                            QRIS Xendit
                        </button>
                    </div>

                    @if ($paymentMethod === 'cash')
                        <div class="flex items-end gap-2">
                            <div class="flex-1">
                                <x-input name="amountPaid" label="Uang Diterima (Rp)" type="number" min="0" wire:model.live="amountPaid" />
                            </div>
                            <x-button type="button" variant="secondary" wire:click="setExactCash">Uang Pas</x-button>
                        </div>
                        @if ($this->cartTotal > 0 && $amountPaid >= $this->cartTotal)
                            <div class="flex items-center justify-between rounded-xl bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                                <span>Kembalian</span>
                                <span class="font-extrabold tabular-nums">Rp {{ number_format($amountPaid - $this->cartTotal, 0, ',', '.') }}</span>
                            </div>
                        @endif
                    @else
                        <p class="rounded-xl bg-canvas px-3 py-2 text-[11px] text-slate-500 dark:bg-slate-950">
                            Stok dipotong otomatis setelah QRIS Xendit terverifikasi.
                        </p>
                    @endif

                    <x-button type="button" wire:click="checkout" :disabled="$cart === []" class="w-full">
                        {{ $paymentMethod === 'cash' ? 'Bayar Tunai' : 'Buat QRIS Xendit' }}
                    </x-button>
                </div>
            </section>
        </div>

        {{-- Riwayat Transaksi Shift Ini --}}
        <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Riwayat Shift Ini</h2>
                <span class="text-xs text-slate-400 tabular-nums">{{ $this->shiftSales->count() }} nota</span>
            </div>

            @if ($voidingSaleId !== null)
                <div class="mt-4 rounded-xl border border-amber-300/80 bg-amber-50/70 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                    <p class="text-xs font-bold text-amber-900 dark:text-amber-300">Ajukan Void (Persetujuan Admin)</p>
                    @error('void') <p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                    <form wire:submit="submitVoidRequest" class="mt-2.5 flex flex-wrap items-end gap-2">
                        <div class="min-w-[16rem] flex-1">
                            <x-input name="voidReason" label="Alasan Void" wire:model="voidReason" placeholder="Salah input barang" required />
                        </div>
                        <x-button type="submit" variant="danger">Kirim</x-button>
                        <x-button type="button" variant="secondary" wire:click="cancelVoid">Batal</x-button>
                    </form>
                </div>
            @endif

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[40rem] text-left text-xs">
                    <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                        <tr>
                            <th class="pb-2.5 pe-3 font-semibold">Invoice</th>
                            <th class="pb-2.5 pe-3 font-semibold">Metode</th>
                            <th class="pb-2.5 pe-3 text-right font-semibold">Total</th>
                            <th class="pb-2.5 pe-3 font-semibold">Status</th>
                            <th class="pb-2.5 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        @forelse ($this->shiftSales as $sale)
                            <tr wire:key="sale-{{ $sale->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="py-3 pe-3 font-mono font-bold text-slate-900 dark:text-white">{{ $sale->invoice_number }}</td>
                                <td class="py-3 pe-3 font-semibold uppercase text-slate-600 dark:text-slate-300">{{ $sale->payment_method }}</td>
                                <td class="py-3 pe-3 text-right font-bold text-slate-900 tabular-nums dark:text-white">
                                    Rp {{ number_format((int) $sale->total_amount, 0, ',', '.') }}
                                </td>
                                <td class="py-3 pe-3">
                                    <x-status-badge :status="$sale->status === 'paid' ? 'active' : ($sale->status === 'void_requested' ? 'pending' : 'default')">
                                        {{ strtoupper((string) $sale->status) }}
                                    </x-status-badge>
                                </td>
                                <td class="py-3 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a
                                            href="{{ route('koperasi.pos.receipt', ['koperasi' => $koperasiSlug, 'sale' => $sale->id]) }}"
                                            target="_blank"
                                            class="inline-flex min-h-9 items-center rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                        >
                                            Struk
                                        </a>
                                        @if ($sale->status === 'paid')
                                            <button
                                                type="button"
                                                wire:click="startVoid({{ $sale->id }})"
                                                class="min-h-9 rounded-lg border border-red-200 bg-red-50/70 px-3 text-xs font-semibold text-red-700 hover:bg-red-100 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-400"
                                            >
                                                Void
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-xs text-slate-400">Belum ada transaksi pada shift ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>