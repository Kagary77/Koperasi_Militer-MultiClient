{{--
============================================================================
HALAMAN DASHBOARD OPERASIONAL KOPERASI (resources/views/koperasi/dashboard.blade.php)
============================================================================
Fungsi:
  Menyajikan ringkasan kinerja harian (WIB), antrean pesanan online yang perlu
  segera diproses, peringatan produk stok menipis, serta tombol pintasan cepat
  menuju Terminal POS, Pesanan Online, Produk, dan Etalase Publik.

Korelasi:
  - Controller pemanggil : App\Http\Controllers\Koperasi\KoperasiDashboardController
  - Layout induk         : resources/views/components/layouts/koperasi.blade.php
============================================================================
--}}

@php
    $user = auth('web')->user();
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
@endphp

<x-layouts.koperasi :koperasi="$koperasi" title="Dashboard Operasional">
    {{-- Header Identitas Unit Koperasi & Aksi Cepat --}}
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</h1>
                <x-status-badge :status="$koperasi->status">
                    {{ $koperasi->isActive() ? 'AKTIF' : 'NONAKTIF' }}
                </x-status-badge>
            </div>
            <p class="mt-1 text-xs text-slate-500">
                Tanggal: <strong>{{ $todayLabel }} (WIB)</strong> ·
                Jam Operasional: {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }} WIB ·
                Mode Xendit: <strong>{{ $koperasi->usesCustomXendit() ? 'Override Unit' : 'Default Xendit Pusat' }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
                class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-4 text-xs font-bold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
            >
                Buka Terminal POS →
            </a>
            @if (\Illuminate\Support\Facades\Route::has('customer.catalog.show'))
                <a
                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasi->slug]) }}"
                    target="_blank"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                >
                    Lihat Etalase Publik ↗
                </a>
            @endif
        </div>
    </section>

    {{-- Grid 6 Kartu KPI Real-Time --}}
    <section class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {{-- KPI 1: Omzet Hari Ini --}}
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Omzet Hari Ini (WIB)</p>
            <p class="mt-2 text-2xl font-extrabold text-slate-900 dark:text-white">
                Rp {{ number_format($kpis['today_sales'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $kpis['today_transactions'] }} transaksi (POS Rp {{ number_format($kpis['today_pos_sales'], 0, ',', '.') }} · Online Rp {{ number_format($kpis['today_online_sales'], 0, ',', '.') }})
            </p>
        </div>

        {{-- KPI 2: Pesanan Online Aktif --}}
        <a
            href="{{ route('koperasi.orders.index', ['koperasi' => $koperasi->slug]) }}"
            class="block rounded-xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
        >
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pesanan Online Aktif</p>
            <p class="mt-2 text-3xl font-extrabold {{ $kpis['active_orders'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">
                {{ $kpis['active_orders'] }}
            </p>
            <p class="mt-1 text-xs text-slate-500">Berstatus dibayar, disiapkan, atau siap diambil</p>
        </a>

        {{-- KPI 3: Produk & Stok Kritis --}}
        <a
            href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}"
            class="block rounded-xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
        >
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Katalog Produk</p>
            <p class="mt-2 text-3xl font-extrabold text-slate-900 dark:text-white">{{ $kpis['total_products'] }}</p>
            <p class="mt-1 text-xs {{ $kpis['low_stock_products'] > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-500' }}">
                {{ $kpis['low_stock_products'] }} produk stok menipis / habis (≤ 5)
            </p>
        </a>

        {{-- KPI 4: Shift Kasir Terbuka --}}
        <a
            href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
            class="block rounded-xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
        >
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Shift Kasir Terbuka</p>
            <p class="mt-2 text-3xl font-extrabold text-emerald-700 dark:text-emerald-400">{{ $kpis['open_shifts'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Terminal kasir aktif melayani penjualan langsung</p>
        </a>

        @if ($user?->isAdminKoperasi())
            {{-- KPI 5: Persetujuan Void Menunggu (Khusus Admin Koperasi) --}}
            <a
                href="{{ route('koperasi.pos.voids', ['koperasi' => $koperasi->slug]) }}"
                class="block rounded-xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
            >
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pengajuan Void POS</p>
                <p class="mt-2 text-3xl font-extrabold {{ $kpis['pending_voids'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white' }}">
                    {{ $kpis['pending_voids'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">Menunggu persetujuan atau penolakan Admin</p>
            </a>

            {{-- KPI 6: Pengaduan Pelanggan Aktif (Khusus Admin Koperasi) --}}
            <a
                href="{{ route('koperasi.complaints.index', ['koperasi' => $koperasi->slug]) }}"
                class="block rounded-xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600"
            >
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Tiket Pengaduan Aktif</p>
                <p class="mt-2 text-3xl font-extrabold {{ $kpis['open_complaints'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">
                    {{ $kpis['open_complaints'] }}
                </p>
                <p class="mt-1 text-xs text-slate-500">Berstatus terbuka atau sedang ditindaklanjuti</p>
            </a>
        @endif
    </section>

    {{-- Grid Dua Kolom: Antrean Pesanan Online & Peringatan Stok Kritis --}}
    <section class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Panel Pesanan Online Perlu Tindak Lanjut --}}
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold">Antrean Pesanan Online Terbaru</h2>
                <a href="{{ route('koperasi.orders.index', ['koperasi' => $koperasi->slug]) }}" class="text-xs font-semibold underline">
                    Lihat Semua
                </a>
            </div>

            <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($actionableOrders as $order)
                    <div class="flex items-center justify-between gap-3 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-mono text-xs font-bold">{{ $order->order_number }}</p>
                            <p class="truncate text-xs text-slate-500">
                                {{ $order->customer?->name ?? 'Anggota' }} ·
                                {{ optional($order->created_at)?->setTimezone($tz)->format('H:i') }} WIB
                            </p>
                        </div>
                        <div class="flex items-center gap-2 text-right">
                            <span class="font-bold">Rp {{ number_format((int) $order->total_amount, 0, ',', '.') }}</span>
                            <x-status-badge :status="$order->status === 'ready' ? 'active' : 'pending'">
                                {{ strtoupper((string) $order->status) }}
                            </x-status-badge>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">Tidak ada pesanan online yang menunggu tindak lanjut.</p>
                @endforelse
            </div>
        </div>

        {{-- Panel Peringatan Stok Menipis / Habis --}}
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold">Peringatan Stok Menipis (≤ 5)</h2>
                <a href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}" class="text-xs font-semibold underline">
                    Kelola Stok
                </a>
            </div>

            <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($lowStockItems as $item)
                    <div class="flex items-center justify-between gap-3 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $item->name }}</p>
                            <p class="text-xs text-slate-500">
                                Status katalog: {{ $item->is_available ? 'Tersedia' : 'Ditandai Habis' }}
                            </p>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-0.5 font-mono text-xs font-bold {{ (int) $item->stock === 0 ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                            Sisa {{ (int) $item->stock }} {{ $item->unit?->name }}
                        </span>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">Seluruh stok produk berada pada batas aman.</p>
                @endforelse
            </div>
        </div>
    </section>
</x-layouts.koperasi>