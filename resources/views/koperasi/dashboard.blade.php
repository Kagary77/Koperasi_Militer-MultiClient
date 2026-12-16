{{--
============================================================================
HALAMAN DASHBOARD OPERASIONAL KOPERASI — SIKOPMAS (Modern Tactical Minimalist)
============================================================================
Fungsi:
  Menyajikan ringkasan kinerja unit koperasi secara elegan dan minim teks:
  1. Baris aksi ringkas (Ekspor PDF, Etalase Publik, & Buka Kasir POS).
  2. 4 Kartu KPI real-time (Omzet Hari Ini, Pesanan Online, Transaksi POS, Stok Kritis).
  3. Grafik Batang Tren Penjualan 7 Hari (POS vs Online) dari data nyata MariaDB.
  4. Panel Antrean Pesanan Online, Stok Menipis (tombol Restock), & Aksi Cepat.

Korelasi:
  - Controller : `App\Http\Controllers\Koperasi\KoperasiDashboardController`
  - Layout     : `resources/views/components/layouts/koperasi.blade.php`
============================================================================
--}}

@php
    $user = auth('web')->user();
    $isAdmin = (bool) $user?->isAdminKoperasi();
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
    $hasTrendData = collect($trend)->contains(fn (array $d): bool => $d['pos'] > 0 || $d['online'] > 0);
@endphp

<x-layouts.koperasi :koperasi="$koperasi" title="Dashboard">
    <div class="space-y-6">
        {{-- Header Ringkas Tanpa Banner Berat --}}
        <section class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">
                        {{ $koperasi->name }}
                    </h1>
                    <x-status-badge :status="$koperasi->status">
                        {{ $koperasi->isActive() ? 'Aktif' : 'Nonaktif' }}
                    </x-status-badge>
                </div>
                <p class="mt-1 font-mono text-xs text-slate-500">
                    {{ $todayLabel }} WIB · {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($isAdmin)
                    <a
                        href="{{ route('koperasi.reports.export.pdf', ['koperasi' => $koperasi->slug, 'start' => $todayDate, 'end' => $todayDate, 'channel' => 'all']) }}"
                        target="_blank"
                        class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <svg class="size-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                        <span>PDF Hari Ini</span>
                    </a>
                @endif

                <a
                    href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
                    class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-brand-900 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                >
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                    </svg>
                    <span>Kasir POS</span>
                </a>
            </div>
        </section>

        {{-- Grid 4 Kartu KPI Minimalis --}}
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {{-- KPI 1: Omzet Hari Ini --}}
            <article class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Omzet Hari Ini (WIB)</p>
                    <span class="flex size-8 items-center justify-center rounded-lg bg-brand-50 text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </span>
                </div>

                <div class="mt-3">
                    <p class="text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums dark:text-white">
                        Rp {{ number_format($kpis['today_sales'], 0, ',', '.') }}
                    </p>
                    @if ($kpis['growth_pct'] !== null)
                        <p class="mt-1 text-xs font-semibold tabular-nums {{ $kpis['growth_pct'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                            {{ $kpis['growth_pct'] >= 0 ? '+' : '' }}{{ $kpis['growth_pct'] }}% <span class="font-normal text-slate-400">vs kemarin</span>
                        </p>
                    @else
                        <p class="mt-1 text-xs text-slate-400 tabular-nums">{{ $kpis['today_transactions'] }} transaksi sah</p>
                    @endif
                </div>

                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px] font-medium text-slate-500 tabular-nums dark:border-slate-800">
                    <span>POS {{ $kpis['pos_share_pct'] }}%</span>
                    <span>Online {{ $kpis['online_share_pct'] }}%</span>
                </div>
            </article>

            {{-- KPI 2: Pesanan Online --}}
            <a
                href="{{ route('koperasi.orders.index', ['koperasi' => $koperasi->slug]) }}"
                class="group flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs transition hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-brand-700"
            >
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pesanan Online</p>
                    <span class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z" />
                        </svg>
                    </span>
                </div>

                <div class="mt-3">
                    <p class="text-2xl font-extrabold tracking-tight tabular-nums {{ $kpis['active_orders'] > 0 ? 'text-slate-900 dark:text-white' : 'text-slate-900 dark:text-white' }}">
                        {{ $kpis['active_orders'] }}
                        <span class="text-xs font-semibold text-slate-400">aktif</span>
                    </p>
                    <p class="mt-1 text-xs tabular-nums">
                        <span class="font-semibold text-amber-600 dark:text-amber-400">{{ $kpis['orders_to_process'] }} proses</span>
                        <span class="text-slate-300 dark:text-slate-700">·</span>
                        <span class="font-medium text-emerald-600 dark:text-emerald-400">{{ $kpis['orders_ready'] }} siap</span>
                    </p>
                </div>

                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px] font-semibold text-brand-800 group-hover:text-brand-600 dark:border-slate-800 dark:text-brand-400">
                    <span class="font-normal text-slate-500">Pick-up loket</span>
                    <span>Kelola →</span>
                </div>
            </a>

            {{-- KPI 3: Transaksi POS --}}
            <a
                href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
                class="group flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs transition hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-brand-700"
            >
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Transaksi POS</p>
                    <span class="flex size-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z" />
                        </svg>
                    </span>
                </div>

                <div class="mt-3">
                    <p class="text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums dark:text-white">
                        {{ $kpis['today_pos_tx'] }}
                        <span class="text-xs font-semibold text-slate-400">nota</span>
                    </p>
                    <p class="mt-1 text-xs font-medium text-emerald-600 tabular-nums dark:text-emerald-400">
                        Rp {{ number_format($kpis['today_pos_sales'], 0, ',', '.') }}
                    </p>
                </div>

                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px] font-medium dark:border-slate-800">
                    <span class="text-slate-500">Shift terbuka: <strong class="tabular-nums text-slate-800 dark:text-slate-200">{{ $kpis['open_shifts'] }}</strong></span>
                    <span class="font-bold {{ $kpis['open_shifts'] > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                        {{ $kpis['open_shifts'] > 0 ? 'AKTIF' : 'TUTUP' }}
                    </span>
                </div>
            </a>

            {{-- KPI 4: Stok Kritis --}}
            <a
                href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}"
                class="group flex flex-col justify-between rounded-2xl border p-5 shadow-2xs transition {{ $kpis['low_stock_products'] > 0 ? 'border-red-200/80 bg-white hover:border-red-300 dark:border-red-900/50 dark:bg-slate-900' : 'border-slate-200/80 bg-white hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold uppercase tracking-wider {{ $kpis['low_stock_products'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-500' }}">
                        Stok Kritis
                    </p>
                    <span class="flex size-8 items-center justify-center rounded-lg {{ $kpis['low_stock_products'] > 0 ? 'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400' : 'bg-slate-100 text-slate-500 dark:bg-slate-800' }}">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                    </span>
                </div>

                <div class="mt-3">
                    <p class="text-2xl font-extrabold tracking-tight tabular-nums {{ $kpis['low_stock_products'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white' }}">
                        {{ $kpis['low_stock_products'] }}
                        <span class="text-xs font-semibold text-slate-400">item</span>
                    </p>
                    <p class="mt-1 text-xs text-slate-500 tabular-nums">Batas ≤ 5 unit</p>
                </div>

                <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px] font-semibold dark:border-slate-800">
                    <span class="font-normal text-slate-500 tabular-nums">{{ $kpis['total_products'] }} total produk</span>
                    <span class="{{ $kpis['low_stock_products'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-brand-800 dark:text-brand-400' }}">Restock →</span>
                </div>
            </a>
        </section>

        {{-- Grid Konten Utama (8 Kolom Kiri + 4 Kolom Kanan) --}}
        <section class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            {{-- Kolom Kiri: Grafik Tren 7 Hari + Antrean Pesanan Online --}}
            <div class="space-y-6 xl:col-span-8">
                {{-- Grafik Batang Tren Penjualan 7 Hari (Data Nyata MariaDB) --}}
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tren Penjualan 7 Hari</h2>
                            <p class="text-xs text-slate-400">Omzet POS vs Online (WIB)</p>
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
                                    {{-- Tooltip Hover Ringkas --}}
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

                                    <span class="text-[11px] {{ $bar['is_today'] ? 'font-bold text-slate-900 dark:text-white' : 'font-medium text-slate-500' }}">
                                        {{ $bar['label'] }}
                                    </span>
                                </div>
                            @endforeach
                        </div>

                        @if (! $hasTrendData)
                            <p class="mt-2 text-center text-[11px] text-slate-400">Belum ada transaksi tercatat dalam 7 hari terakhir.</p>
                        @endif
                    </div>
                </div>

                {{-- Tabel Antrean Pesanan Online Minimalis --}}
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pesanan Online Aktif</h2>
                        <a
                            href="{{ route('koperasi.orders.index', ['koperasi' => $koperasi->slug]) }}"
                            class="text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400"
                        >
                            Lihat Semua →
                        </a>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        @if ($actionableOrders->isEmpty())
                            <p class="py-8 text-center text-xs text-slate-400">Tidak ada pesanan online yang menunggu tindak lanjut.</p>
                        @else
                            <table class="w-full min-w-[34rem] text-left text-xs">
                                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                                    <tr>
                                        <th class="pb-2.5 pe-3 font-semibold">No. Pesanan</th>
                                        <th class="pb-2.5 pe-3 font-semibold">Pemesan</th>
                                        <th class="pb-2.5 pe-3 font-semibold">Item</th>
                                        <th class="pb-2.5 pe-3 text-right font-semibold">Total</th>
                                        <th class="pb-2.5 text-right font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                                    @foreach ($actionableOrders as $order)
                                        @php
                                            $itemsSummary = $order->items
                                                ->take(2)
                                                ->map(fn ($it): string => $it->product_name.' ×'.$it->quantity)
                                                ->implode(', ');
                                            $extraItems = max(0, $order->items->count() - 2);
                                            [$badgeStatus, $statusLabel] = match ($order->status) {
                                                'paid' => ['pending', 'Lunas'],
                                                'processing' => ['pending', 'Diproses'],
                                                'ready' => ['active', 'Siap Ambil'],
                                                default => ['default', strtoupper((string) $order->status)],
                                            };
                                        @endphp
                                        <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                            <td class="py-3 pe-3 font-mono font-bold text-slate-900 dark:text-white">
                                                {{ $order->order_number }}
                                            </td>
                                            <td class="py-3 pe-3">
                                                <p class="font-semibold text-slate-800 dark:text-slate-200">{{ $order->customer?->name ?? 'Anggota' }}</p>
                                                <p class="font-mono text-[10px] text-slate-400">{{ optional($order->created_at)?->setTimezone($tz)->format('H:i') }} WIB</p>
                                            </td>
                                            <td class="max-w-[14rem] truncate py-3 pe-3 text-slate-600 dark:text-slate-400">
                                                {{ $itemsSummary ?: '-' }}@if ($extraItems > 0) +{{ $extraItems }} @endif
                                            </td>
                                            <td class="py-3 pe-3 text-right font-bold text-slate-900 tabular-nums dark:text-white">
                                                Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}
                                            </td>
                                            <td class="py-3 text-right">
                                                <x-status-badge :status="$badgeStatus">{{ $statusLabel }}</x-status-badge>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Kolom Kanan: Stok Kritis + Aksi Cepat --}}
            <div class="space-y-6 xl:col-span-4">
                {{-- Panel Stok Menipis --}}
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Stok Menipis</h2>
                        <span class="rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums {{ $kpis['low_stock_products'] > 0 ? 'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400' : 'bg-slate-100 text-slate-500 dark:bg-slate-800' }}">
                            {{ $kpis['low_stock_products'] }} item
                        </span>
                    </div>

                    <div class="mt-4 space-y-2.5">
                        @forelse ($lowStockItems as $item)
                            <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-canvas/80 px-3.5 py-2.5 dark:border-slate-800 dark:bg-slate-950/60">
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-bold text-slate-900 dark:text-white">{{ $item->name }}</p>
                                    <p class="mt-0.5 text-[11px] font-semibold tabular-nums {{ (int) $item->stock === 0 ? 'text-red-600 dark:text-red-400' : 'text-amber-600 dark:text-amber-400' }}">
                                        Sisa {{ (int) $item->stock }} {{ $item->unit?->name ?? 'pcs' }}
                                    </p>
                                </div>
                                <a
                                    href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}"
                                    class="inline-flex min-h-9 shrink-0 items-center rounded-lg bg-brand-900 px-3 text-[11px] font-semibold text-white transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                                >
                                    Restock
                                </a>
                            </div>
                        @empty
                            <p class="py-6 text-center text-xs text-slate-400">Seluruh stok berada pada batas aman.</p>
                        @endforelse
                    </div>

                    <a
                        href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}"
                        class="mt-4 flex min-h-10 w-full items-center justify-center rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                    >
                        Kelola Inventaris →
                    </a>
                </div>

                {{-- Panel Aksi Cepat Operasional --}}
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Aksi Cepat</h2>

                    <div class="mt-3 space-y-2">
                        <a
                            href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
                            class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                        >
                            <span>Shift &amp; Kasir POS</span>
                            <span class="text-slate-400">→</span>
                        </a>

                        @if ($isAdmin)
                            <a
                                href="{{ route('koperasi.pos.voids', ['koperasi' => $koperasi->slug]) }}"
                                class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                            >
                                <span>Persetujuan Void</span>
                                @if ($kpis['pending_voids'] > 0)
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-bold text-red-700 tabular-nums dark:bg-red-900/50 dark:text-red-300">
                                        {{ $kpis['pending_voids'] }}
                                    </span>
                                @else
                                    <span class="text-slate-400">→</span>
                                @endif
                            </a>

                            <a
                                href="{{ route('koperasi.complaints.index', ['koperasi' => $koperasi->slug]) }}"
                                class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                            >
                                <span>Pengaduan Pelanggan</span>
                                @if ($kpis['open_complaints'] > 0)
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 tabular-nums dark:bg-amber-900/50 dark:text-amber-300">
                                        {{ $kpis['open_complaints'] }}
                                    </span>
                                @else
                                    <span class="text-slate-400">→</span>
                                @endif
                            </a>

                            <a
                                href="{{ route('koperasi.reports.index', ['koperasi' => $koperasi->slug]) }}"
                                class="flex min-h-11 items-center justify-between rounded-xl border border-slate-100 bg-canvas/80 px-3.5 text-xs font-semibold text-slate-700 transition hover:border-brand-300 hover:bg-white dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-200"
                            >
                                <span>Laporan Penjualan</span>
                                <span class="text-slate-400">→</span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-layouts.koperasi>