<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: DASHBOARD NASIONAL PUSAT (`reporting::pusat-dashboard`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka konsolidasi eksekutif nasional khusus Super Admin Pusat:
 *   1. Pemilih periode cepat WIB (`Hari Ini`, `7 Hari`, `Bulan Ini`).
 *   2. 4 Kartu KPI Minimalis (Omzet Nasional, POS vs Online, Unit Koperasi, Anggota).
 *   3. Grafik Batang Tren Nasional 7 Hari (POS vs Online) + Aksi Cepat Pusat.
 *   4. Tabel Peringkat Kinerja seluruh unit koperasi lengkap dengan proporsi omzet.
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Reporting\Services\PusatDashboardService`.
 *   - Otorisasi      : Guard `web`, peran `super_admin` aktif (dicek ulang di `booted()`).
 * ============================================================================
 */

use App\Models\User;
use App\Modules\Reporting\Services\PusatDashboardService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $preset = 'month';

    public string $startDate = '';

    public string $endDate = '';

    public function mount(): void
    {
        $this->applyPreset('month');
    }

    /**
     * Penjaga otorisasi khusus Super Admin Pusat di setiap siklus permintaan Livewire.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
     * Menerapkan jendela tanggal pantauan nasional berbasis zona waktu WIB.
     */
    public function applyPreset(string $preset): void
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz);

        $this->preset = in_array($preset, ['today', '7days', 'month'], true) ? $preset : 'month';

        if ($this->preset === 'today') {
            $this->startDate = $today->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        } elseif ($this->preset === '7days') {
            $this->startDate = $today->copy()->subDays(6)->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        } else {
            $this->startDate = $today->copy()->startOfMonth()->format('Y-m-d');
            $this->endDate = $today->format('Y-m-d');
        }

        unset($this->data);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function data(): array
    {
        return app(PusatDashboardService::class)->summary($this->startDate, $this->endDate);
    }
};
?>

@php
    $kpis = $this->data['kpis'];
    $trend = $this->data['trend'];
    $ranking = $this->data['ranking'];
    $hasTrendData = collect($trend)->contains(fn (array $d): bool => $d['pos'] > 0 || $d['online'] > 0);
@endphp

<div class="space-y-6">
    {{-- Header Ringkas & Pemilih Periode Segmented --}}
    <section class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">
                Ringkasan Nasional
            </h1>
            <p class="mt-1 font-mono text-xs text-slate-500">
                {{ $startDate }} — {{ $endDate }} WIB
            </p>
        </div>

        <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            @foreach (['today' => 'Hari Ini', '7days' => '7 Hari', 'month' => 'Bulan Ini'] as $key => $label)
                <button
                    type="button"
                    wire:click="applyPreset('{{ $key }}')"
                    @class([
                        'min-h-9 rounded-lg px-3.5 text-xs font-semibold transition',
                        'bg-brand-900 text-white shadow-2xs dark:bg-brand-500 dark:text-brand-950' => $preset === $key,
                        'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' => $preset !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </section>

    {{-- 4 Kartu KPI Nasional Minimalis --}}
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- KPI 1: Omzet Nasional --}}
        <article class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Omzet Nasional</p>
                <span class="flex size-8 items-center justify-center rounded-lg bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </span>
            </div>

            <div class="mt-3">
                <p class="text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums dark:text-white" data-test="pusat-national-sales">
                    Rp {{ number_format((int) $kpis['national_sales'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-slate-400 tabular-nums">{{ number_format((int) $kpis['national_transactions'], 0, ',', '.') }} transaksi sah</p>
            </div>

            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px] font-medium text-slate-500 tabular-nums dark:border-slate-800">
                <span>POS {{ $kpis['pos_share_pct'] }}%</span>
                <span>Online {{ $kpis['online_share_pct'] }}%</span>
            </div>
        </article>

        {{-- KPI 2: Distribusi POS vs Online --}}
        <article class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Kanal Penjualan</p>
                <span class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0020.25 18V6A2.25 2.25 0 0018 3.75H6A2.25 2.25 0 003.75 6v12A2.25 2.25 0 006 20.25z" />
                    </svg>
                </span>
            </div>

            <div class="mt-3 space-y-1">
                <p class="flex items-baseline justify-between text-xs">
                    <span class="text-slate-500">POS</span>
                    <span class="font-bold text-slate-900 tabular-nums dark:text-white">Rp {{ number_format((int) $kpis['pos_sales'], 0, ',', '.') }}</span>
                </p>
                <p class="flex items-baseline justify-between text-xs">
                    <span class="text-slate-500">Online</span>
                    <span class="font-bold text-emerald-600 tabular-nums dark:text-emerald-400">Rp {{ number_format((int) $kpis['online_sales'], 0, ',', '.') }}</span>
                </p>
            </div>

            <div class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
                <div class="flex h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                    <div style="width: {{ $kpis['pos_share_pct'] }}%" class="bg-brand-900 dark:bg-brand-500"></div>
                    <div style="width: {{ $kpis['online_share_pct'] }}%" class="bg-brand-400"></div>
                </div>
            </div>
        </article>

        {{-- KPI 3: Unit Koperasi --}}
        <a
            href="{{ route('pusat.koperasi.index') }}"
            class="group flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs transition hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-brand-700"
        >
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Unit Koperasi</p>
                <span class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15" />
                    </svg>
                </span>
            </div>

            <div class="mt-3">
                <p class="text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums dark:text-white">
                    {{ $kpis['active_koperasi'] }}
                    <span class="text-sm font-semibold text-slate-400">/ {{ $kpis['total_koperasi'] }}</span>
                </p>
                <p class="mt-1 text-xs text-slate-500 tabular-nums">
                    {{ $kpis['suspended_koperasi'] }} nonaktif
                </p>
            </div>

            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px] font-semibold text-brand-800 group-hover:text-brand-600 dark:border-slate-800 dark:text-brand-400">
                <span class="font-normal text-slate-500">Satuan terdaftar</span>
                <span>Kelola →</span>
            </div>
        </a>

        {{-- KPI 4: Anggota Terdaftar --}}
        <article class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Anggota</p>
                <span class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0z" />
                    </svg>
                </span>
            </div>

            <div class="mt-3">
                <p class="text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums dark:text-white">
                    {{ number_format((int) $kpis['total_customers'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-slate-500">Akun pembeli aktif</p>
            </div>

            <div class="mt-4 border-t border-slate-100 pt-3 text-[11px] text-slate-400 dark:border-slate-800">
                Lintas seluruh satuan
            </div>
        </article>
    </section>

    {{-- Grid Tengah: Grafik Tren Nasional 7 Hari (8 Kolom) + Aksi Cepat (4 Kolom) --}}
    <section class="grid grid-cols-1 gap-6 xl:grid-cols-12">
        {{-- Grafik Batang Tren Nasional 7 Hari --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs xl:col-span-8 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tren Nasional 7 Hari</h2>
                    <p class="text-xs text-slate-400">Akumulasi POS vs Online (WIB)</p>
                </div>

                <div class="flex items-center gap-4 text-xs font-medium text-slate-600 dark:text-slate-300">
                    <span class="flex items-center gap-1.5">
                        <span class="size-2.5 rounded-sm bg-brand-900 dark:bg-brand-500"></span>
                        POS
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="size-2.5 rounded-sm bg-brand-400"></span>
                        Online
                    </span>
                </div>
            </div>

            <div class="mt-5 rounded-xl bg-canvas/80 px-4 pb-3 pt-6 dark:bg-slate-950/60">
                <div class="grid h-44 grid-cols-7 items-end gap-2 sm:gap-4">
                    @foreach ($trend as $bar)
                        <div class="group relative flex h-full flex-col items-center justify-end gap-2">
                            <div class="pointer-events-none absolute -top-2 z-10 hidden -translate-y-full whitespace-nowrap rounded-lg bg-slate-900 px-2.5 py-1.5 text-[10px] font-medium text-white shadow-md group-hover:block dark:bg-slate-800">
                                <p class="font-bold">{{ $bar['date'] }}</p>
                                <p class="tabular-nums">POS: Rp {{ number_format($bar['pos'], 0, ',', '.') }}</p>
                                <p class="tabular-nums text-brand-400">Online: Rp {{ number_format($bar['online'], 0, ',', '.') }}</p>
                            </div>

                            <div class="flex h-36 w-full max-w-[3.2rem] items-end justify-center gap-1">
                                <div
                                    style="height: {{ $bar['pos_pct'] }}%"
                                    class="w-1/2 rounded-t-md transition-all duration-300 {{ $bar['pos'] > 0 ? 'bg-brand-900 group-hover:bg-brand-700 dark:bg-brand-500' : 'bg-slate-200/80 dark:bg-slate-800' }}"
                                ></div>
                                <div
                                    style="height: {{ $bar['online_pct'] }}%"
                                    class="w-1/2 rounded-t-md transition-all duration-300 {{ $bar['online'] > 0 ? 'bg-brand-400 group-hover:bg-emerald-500' : 'bg-slate-200/60 dark:bg-slate-800/70' }}"
                                ></div>
                            </div>

                            <span class="text-[11px] {{ $bar['is_latest'] ? 'font-bold text-slate-900 dark:text-white' : 'font-medium text-slate-500' }}">
                                {{ $bar['label'] }}
                            </span>
                        </div>
                    @endforeach
                </div>

                @if (! $hasTrendData)
                    <p class="mt-2 text-center text-[11px] text-slate-400">Belum ada transaksi nasional dalam 7 hari terakhir.</p>
                @endif
            </div>
        </div>

        {{-- Aksi Cepat Pusat --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs xl:col-span-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Aksi Cepat</h2>

            <div class="mt-4 space-y-2.5">
                <a
                    href="{{ route('pusat.koperasi.index') }}"
                    class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                >
                    <span>Tambah / Kelola Unit</span>
                    <span class="text-slate-400">→</span>
                </a>
                <a
                    href="{{ route('pusat.governance.index') }}"
                    class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                >
                    <span>Tarif PPN &amp; Master Global</span>
                    <span class="text-slate-400">→</span>
                </a>
                <a
                    href="{{ route('pusat.reports.index') }}"
                    class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                >
                    <span>Laporan Konsolidasi</span>
                    <span class="text-slate-400">→</span>
                </a>
                <a
                    href="{{ route('pusat.audit-logs.index') }}"
                    class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                >
                    <span>Audit Log Nasional</span>
                    <span class="text-slate-400">→</span>
                </a>
            </div>
        </div>
    </section>

    {{-- Peringkat Performa Unit Koperasi --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Peringkat Unit Koperasi</h2>
            <span class="text-xs text-slate-400 tabular-nums">{{ count($ranking) }} unit</span>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">#</th>
                        <th class="pb-2.5 pe-3 font-semibold">Unit Koperasi</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">POS</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Online</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Transaksi</th>
                        <th class="pb-2.5 text-right font-semibold">Total Omzet</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($ranking as $idx => $row)
                        <tr wire:key="kop-rank-{{ $row['id'] }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pe-3 font-mono font-semibold text-slate-400">{{ $idx + 1 }}</td>
                            <td class="py-3 pe-3 font-bold text-slate-900 dark:text-white">{{ $row['name'] }}</td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$row['status'] === 'active' ? 'active' : 'inactive'">
                                    {{ $row['status'] === 'active' ? 'Aktif' : 'Nonaktif' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 pe-3 text-right text-slate-600 tabular-nums dark:text-slate-300">
                                Rp {{ number_format((int) $row['pos_sales'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 pe-3 text-right text-emerald-700 tabular-nums dark:text-emerald-400">
                                Rp {{ number_format((int) $row['online_sales'], 0, ',', '.') }}
                            </td>
                            <td class="py-3 pe-3 text-right text-slate-600 tabular-nums dark:text-slate-300">
                                {{ $row['total_transactions'] }}
                            </td>
                            <td class="py-3 text-right font-extrabold text-slate-900 tabular-nums dark:text-white">
                                Rp {{ number_format((int) $row['total_sales'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-slate-400">Belum ada unit koperasi terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>