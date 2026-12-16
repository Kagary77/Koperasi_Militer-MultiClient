<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: LAPORAN PENJUALAN KOPERASI (`reporting::sales-report`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka pelaporan keuangan minimalis khusus Admin Koperasi (`UC-16`):
 *   1. Filter rentang tanggal WIB + preset cepat (`Hari Ini`, `7 Hari`, `Bulan Ini`)
 *      dan kanal (`Semua`, `POS`, `Online`) beserta tombol ekspor CSV & Cetak/PDF.
 *   2. 4 Kartu Ringkasan: Total Omzet, Penjualan POS, Laba Kotor POS (HPP),
 *      dan Penjualan Online (beserta rincian PPN & biaya layanan nasional).
 *   3. Tabel 10 Produk Terlaris & Rincian Transaksi gabungan.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Reporting\Services\KoperasiSalesReportService`.
 *   - Rute ekspor    : `koperasi.reports.export.csv` & `koperasi.reports.export.pdf`.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Models\User;
use App\Modules\Reporting\Services\KoperasiSalesReportService;
use App\Support\Tenancy\KoperasiContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public string $koperasiSlug = '';

    public string $startDate = '';

    public string $endDate = '';

    public string $channel = 'all';

    public string $activePreset = 'month';

    public function mount(int $koperasiId, string $koperasiSlug): void
    {
        $this->koperasiId = $koperasiId;
        $this->koperasiSlug = $koperasiSlug;

        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $this->startDate = now($tz)->startOfMonth()->format('Y-m-d');
        $this->endDate = now($tz)->format('Y-m-d');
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

    public function applyPreset(string $preset): void
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz);
        $this->activePreset = $preset;

        if ($preset === 'today') {
            $this->startDate = $today->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        } elseif ($preset === '7days') {
            $this->startDate = $today->copy()->subDays(6)->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        } else {
            $this->startDate = $today->copy()->startOfMonth()->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        }

        $this->resetErrorBag('dateRange');
        unset($this->report, $this->exportParams);
    }

    public function updatedStartDate(): void
    {
        $this->activePreset = '';
        $this->normalizeDateRange();
        unset($this->report, $this->exportParams);
    }

    public function updatedEndDate(): void
    {
        $this->activePreset = '';
        $this->normalizeDateRange();
        unset($this->report, $this->exportParams);
    }

    public function updatedChannel(): void
    {
        if (! in_array($this->channel, ['all', 'pos', 'online'], true)) {
            $this->channel = 'all';
        }

        unset($this->report, $this->exportParams);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function report(): array
    {
        [$start, $end] = $this->resolvedDates();
        $koperasi = app(KoperasiContext::class)->koperasi();

        return app(KoperasiSalesReportService::class)->build(
            koperasi: $koperasi,
            startDate: $start,
            endDate: $end,
            channel: $this->channel,
        );
    }

    /** @return array{koperasi: string, start: string, end: string, channel: string} */
    #[Computed]
    public function exportParams(): array
    {
        [$start, $end] = $this->resolvedDates();

        return [
            'koperasi' => $this->koperasiSlug,
            'start' => $start,
            'end' => $end,
            'channel' => $this->channel,
        ];
    }

    private function normalizeDateRange(): void
    {
        $this->resetErrorBag('dateRange');

        if (! $this->isValidDate($this->startDate) || ! $this->isValidDate($this->endDate)) {
            $this->addError('dateRange', 'Format tanggal harus YYYY-MM-DD.');

            return;
        }

        if ($this->endDate < $this->startDate) {
            $this->endDate = $this->startDate;
        }
    }

    /** @return array{0: string, 1: string} */
    private function resolvedDates(): array
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz)->format('Y-m-d');

        $start = $this->isValidDate($this->startDate) ? $this->startDate : now($tz)->startOfMonth()->format('Y-m-d');
        $end = $this->isValidDate($this->endDate) ? $this->endDate : $today;

        if ($end < $start) {
            $end = $start;
        }

        return [$start, $end];
    }

    private function isValidDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }
};
?>

@php
    $summary = $this->report['summary'];
    $topProducts = $this->report['top_products'];
    $transactions = $this->report['transactions'];
@endphp

<div class="space-y-6">
    @error('dateRange')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bar Filter Periode, Preset Segmented, & Ekspor --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl bg-canvas p-1 dark:bg-slate-950">
                @foreach (['today' => 'Hari Ini', '7days' => '7 Hari', 'month' => 'Bulan Ini'] as $key => $label)
                    <button
                        type="button"
                        wire:click="applyPreset('{{ $key }}')"
                        @class([
                            'min-h-9 rounded-lg px-3.5 text-xs font-semibold transition',
                            'bg-brand-900 text-white shadow-2xs dark:bg-brand-500 dark:text-brand-950' => $activePreset === $key,
                            'text-slate-600 hover:text-slate-900 dark:text-slate-300' => $activePreset !== $key,
                        ])
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    href="{{ route('koperasi.reports.export.csv', $this->exportParams) }}"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                    Ekspor CSV
                </a>
                <a
                    href="{{ route('koperasi.reports.export.pdf', $this->exportParams) }}"
                    target="_blank"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-brand-900 px-3.5 text-xs font-semibold text-white shadow-xs hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                >
                    Cetak PDF ↗
                </a>
            </div>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3 dark:border-slate-800">
            <x-input name="startDate" label="Mulai (WIB)" type="date" wire:model.live="startDate" />
            <x-input name="endDate" label="Akhir (WIB)" type="date" wire:model.live="endDate" />
            <div class="flex flex-col gap-1.5">
                <label for="channel" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Kanal</label>
                <select
                    id="channel"
                    wire:model.live="channel"
                    class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm dark:border-slate-700 dark:bg-slate-900"
                >
                    <option value="all">Semua Kanal</option>
                    <option value="pos">POS Saja</option>
                    <option value="online">Online Saja</option>
                </select>
            </div>
        </div>
    </section>

    {{-- 4 Kartu Ringkasan Keuangan --}}
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Omzet</p>
            <p class="mt-2 text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white" data-test="report-total-sales">
                Rp {{ number_format((int) $summary['total_sales'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-400 tabular-nums">{{ (int) $summary['total_transactions'] }} transaksi sah</p>
        </article>

        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omzet POS</p>
            <p class="mt-2 text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white">
                Rp {{ number_format((int) $summary['pos_sales'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-400 tabular-nums">{{ (int) $summary['pos_transactions'] }} nota POS</p>
        </article>

        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Laba Kotor POS</p>
            <p class="mt-2 text-2xl font-extrabold text-emerald-600 tabular-nums dark:text-emerald-400">
                Rp {{ number_format((int) $summary['pos_gross_profit'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-400 tabular-nums">HPP Rp {{ number_format((int) $summary['pos_cogs'], 0, ',', '.') }}</p>
        </article>

        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Omzet Online</p>
            <p class="mt-2 text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white">
                Rp {{ number_format((int) $summary['online_sales'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-400 tabular-nums">
                {{ (int) $summary['online_transactions'] }} order · PPN Rp {{ number_format((int) $summary['online_tax'], 0, ',', '.') }}
                @if ((int) $summary['online_fee'] > 0)
                    · Fee Rp {{ number_format((int) $summary['online_fee'], 0, ',', '.') }}
                @endif
            </p>
        </article>
    </section>

    {{-- 10 Produk Terlaris --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Produk Terlaris</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[30rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-4 font-semibold">Produk</th>
                        <th class="pb-2.5 pe-4 text-right font-semibold">Qty</th>
                        <th class="pb-2.5 text-right font-semibold">Pendapatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($topProducts as $item)
                        <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pe-4 text-sm font-semibold text-slate-900 dark:text-white">{{ $item['product_name'] }}</td>
                            <td class="py-3 pe-4 text-right font-bold text-slate-700 tabular-nums dark:text-slate-300">{{ (int) $item['quantity'] }}</td>
                            <td class="py-3 text-right font-extrabold text-slate-900 tabular-nums dark:text-white">
                                Rp {{ number_format((int) $item['revenue'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="py-8 text-center text-xs text-slate-400">Belum ada penjualan pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Rincian Transaksi --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Rincian Transaksi</h2>
            <span class="text-xs text-slate-400 tabular-nums">{{ count($transactions) }} baris</span>
        </div>

        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[46rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">WIB</th>
                        <th class="pb-2.5 pe-3 font-semibold">Referensi</th>
                        <th class="pb-2.5 pe-3 font-semibold">Kanal</th>
                        <th class="pb-2.5 pe-3 font-semibold">Metode</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        <th class="pb-2.5 pe-3 font-semibold">Petugas / Pemesan</th>
                        <th class="pb-2.5 text-right font-semibold">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($transactions as $row)
                        <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pe-3 font-mono text-[11px] text-slate-400 tabular-nums">{{ $row['date'] }}</td>
                            <td class="py-3 pe-3 font-mono font-bold text-slate-900 dark:text-white">{{ $row['reference'] }}</td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$row['channel'] === 'POS' ? 'default' : 'active'">
                                    {{ $row['channel'] }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 pe-3 font-semibold text-slate-600 dark:text-slate-300">{{ $row['payment_method'] }}</td>
                            <td class="py-3 pe-3 uppercase text-slate-500">{{ $row['status'] }}</td>
                            <td class="py-3 pe-3 font-medium text-slate-800 dark:text-slate-200">{{ $row['actor_name'] }}</td>
                            <td class="py-3 text-right font-extrabold text-slate-900 tabular-nums dark:text-white">
                                Rp {{ number_format((int) $row['total_amount'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6">
                                <x-empty-state title="Tidak ada transaksi" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>