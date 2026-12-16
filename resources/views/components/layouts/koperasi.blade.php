{{--
============================================================================
LAYOUT PORTAL KOPERASI — SIKOPMAS (Modern Tactical Minimalist)
============================================================================
Fungsi:
  Kerangka tata letak elegan & minim teks untuk seluruh halaman Portal Koperasi:
  1. Sidebar cool-tint (#F3F6FB) dengan logo SIKOPMAS, kartu tenant aktif,
     menu berikon SVG 1-2 kata, serta lencana antrean real-time.
  2. Topbar tunggal berisi judul halaman, indikator shift kasir aktif, slot
     aksi cepat ($headerRight), identitas petugas, dan tombol keluar ringkas.

Korelasi:
  - Digunakan oleh `resources/views/koperasi/dashboard.blade.php` serta seluruh
    view di `app/Modules/{Catalog,Pos,Ordering,Reporting}/resources/views/koperasi/*`.
  - Seluruh penghitung lencana & shift dibatasi pada `$koperasi->id` aktif.
============================================================================
--}}

@props(['koperasi', 'title' => 'Dashboard'])

@php
    $user = auth('web')->user();
    $isAdmin = (bool) $user?->isAdminKoperasi();
    $initials = collect(explode(' ', trim((string) ($user?->name ?? 'KM'))))
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');

    // Indikator operasional real-time khusus tenant aktif
    $openShiftCount = \App\Models\CashierShift::query()
        ->withoutGlobalScope('koperasi')
        ->where('koperasi_id', $koperasi->id)
        ->where('status', 'open')
        ->count();

    $activeOrderBadge = \App\Models\Order::query()
        ->withoutGlobalScope('koperasi')
        ->where('koperasi_id', $koperasi->id)
        ->whereIn('status', ['paid', 'processing'])
        ->count();

    $pendingVoidBadge = $isAdmin
        ? \App\Models\Sale::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('status', 'void_requested')
            ->count()
        : 0;

    $openComplaintBadge = $isAdmin
        ? \App\Models\Complaint::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->where('status', 'open')
            ->count()
        : 0;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head', ['title' => $title.' — '.$koperasi->name])
</head>
<body class="min-h-screen bg-canvas text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <div x-data="{ open: false }" class="flex min-h-screen">
        {{-- Backdrop Mobile --}}
        <div
            x-show="open"
            x-cloak
            @click="open = false"
            class="fixed inset-0 z-20 bg-slate-900/40 backdrop-blur-[1px] lg:hidden"
        ></div>

        {{-- Sidebar Navigasi Koperasi --}}
        <aside
            :class="open ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-30 flex w-64 shrink-0 transform flex-col border-r border-slate-200/80 bg-sidebar px-3.5 py-5 transition-transform duration-200 lg:static lg:translate-x-0 dark:border-slate-800 dark:bg-slate-900"
        >
            {{-- Merek SIKOPMAS --}}
            <div class="flex items-center justify-between px-2">
                <a href="{{ route('koperasi.dashboard', ['koperasi' => $koperasi->slug]) }}" class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-brand-900 text-white shadow-xs dark:bg-brand-500 dark:text-brand-950">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 4v5c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V7l7-4z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 12l1.75 1.75L14.75 10" />
                        </svg>
                    </span>
                    <div class="leading-tight">
                        <span class="block text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">SIKOPMAS</span>
                        <span class="inline-block rounded-md bg-brand-100 px-1.5 py-0.5 text-[10px] font-bold tracking-wider text-brand-800 dark:bg-brand-900/60 dark:text-brand-200">
                            KOPERASI
                        </span>
                    </div>
                </a>

                <button
                    type="button"
                    @click="open = false"
                    class="inline-flex size-9 items-center justify-center rounded-lg text-slate-500 hover:bg-white lg:hidden dark:hover:bg-slate-800"
                    aria-label="Tutup menu"
                >
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Kartu Tenant Aktif Ringkas --}}
            <div class="mt-5 rounded-xl border border-slate-200/80 bg-white/90 p-3 shadow-2xs dark:border-slate-800 dark:bg-slate-800/70">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Unit Aktif</span>
                    <span class="size-2 rounded-full bg-emerald-500" title="Operasional Aktif"></span>
                </div>
                <p class="mt-1 truncate text-sm font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</p>
                @if (\Illuminate\Support\Facades\Route::has('customer.catalog.show'))
                    <a
                        href="{{ route('customer.catalog.show', ['koperasi' => $koperasi->slug]) }}"
                        target="_blank"
                        class="mt-1 inline-flex items-center gap-1 font-mono text-[11px] font-medium text-brand-700 hover:text-brand-900 dark:text-brand-400"
                    >
                        <span>Etalase Publik</span>
                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                        </svg>
                    </a>
                @endif
            </div>

            {{-- Navigasi Utama --}}
            <nav class="mt-5 flex flex-1 flex-col gap-1 overflow-y-auto text-sm">
                <a
                    href="{{ route('koperasi.dashboard', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.dashboard'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.dashboard'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.dashboard') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                    </svg>
                    <span>Dashboard</span>
                </a>

                <a
                    href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.pos.index'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.pos.index'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.pos.index') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                    </svg>
                    <span>Kasir POS</span>
                </a>

                <a
                    href="{{ route('koperasi.orders.index', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center justify-between rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.orders.*'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.orders.*'),
                    ])
                >
                    <span class="flex items-center gap-3">
                        <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.orders.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z" />
                        </svg>
                        <span>Pesanan</span>
                    </span>
                    @if ($activeOrderBadge > 0)
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">{{ $activeOrderBadge }}</span>
                    @endif
                </a>

                <a
                    href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.products.*'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.products.*'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.products.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                    </svg>
                    <span>Produk</span>
                </a>

                {{-- Menu Manajemen Khusus Admin Koperasi --}}
                @if ($isAdmin)
                    <div class="my-2 border-t border-slate-200/80 dark:border-slate-800"></div>

                    <a
                        href="{{ route('koperasi.pos.voids', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center justify-between rounded-xl px-3 transition',
                            'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.pos.voids'),
                            'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.pos.voids'),
                        ])
                    >
                        <span class="flex items-center gap-3">
                            <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.pos.voids') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                            </svg>
                            <span>Void POS</span>
                        </span>
                        @if ($pendingVoidBadge > 0)
                            <span class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-bold text-red-700 dark:bg-red-900/50 dark:text-red-300">{{ $pendingVoidBadge }}</span>
                        @endif
                    </a>

                    <a
                        href="{{ route('koperasi.employees.index', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                            'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.employees.*'),
                            'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.employees.*'),
                        ])
                    >
                        <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.employees.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                        </svg>
                        <span>Karyawan</span>
                    </a>

                    <a
                        href="{{ route('koperasi.complaints.index', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center justify-between rounded-xl px-3 transition',
                            'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.complaints.*'),
                            'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.complaints.*'),
                        ])
                    >
                        <span class="flex items-center gap-3">
                            <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.complaints.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z" />
                            </svg>
                            <span>Pengaduan</span>
                        </span>
                        @if ($openComplaintBadge > 0)
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">{{ $openComplaintBadge }}</span>
                        @endif
                    </a>

                    <a
                        href="{{ route('koperasi.reports.index', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                            'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('koperasi.reports.*'),
                            'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('koperasi.reports.*'),
                        ])
                    >
                        <svg class="size-[18px] shrink-0 {{ request()->routeIs('koperasi.reports.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                        </svg>
                        <span>Laporan</span>
                    </a>
                @endif

                @if (\Illuminate\Support\Facades\Route::has('profile.edit'))
                    <div class="my-2 border-t border-slate-200/80 dark:border-slate-800"></div>
                    <a
                        href="{{ route('profile.edit') }}"
                        class="flex min-h-11 items-center gap-3 rounded-xl px-3 font-medium text-slate-600 transition hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60"
                    >
                        <svg class="size-[18px] shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
                        </svg>
                        <span>Pengaturan</span>
                    </a>
                @endif
            </nav>

            {{-- Indikator Jam Operasional Ringkas --}}
            <div class="mt-4 rounded-xl border border-slate-200/70 bg-white/75 px-3 py-2.5 text-[11px] dark:border-slate-800 dark:bg-slate-800/50">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-200">
                        <span class="size-2 rounded-full bg-emerald-500"></span>
                        Sistem Aktif
                    </span>
                    <span class="font-mono text-slate-500">
                        {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }}
                    </span>
                </div>
            </div>
        </aside>

        {{-- Area Konten Utama --}}
        <div class="flex min-w-0 flex-1 flex-col">
            {{-- Topbar Tunggal Minimalis --}}
            <header class="sticky top-0 z-10 flex min-h-16 items-center justify-between gap-3 border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-md lg:px-7 dark:border-slate-800 dark:bg-slate-900/90">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        @click="open = !open"
                        class="inline-flex size-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 lg:hidden dark:border-slate-700 dark:text-slate-300"
                        aria-label="Buka navigasi"
                    >
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>

                    <h2 class="truncate text-base font-bold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h2>

                    <span class="hidden items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600 sm:inline-flex dark:bg-slate-800 dark:text-slate-300">
                        <span class="size-1.5 rounded-full {{ $openShiftCount > 0 ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                        Shift Aktif: <strong class="tabular-nums">{{ $openShiftCount }}</strong>
                    </span>
                </div>

                <div class="flex items-center gap-3">
                    @isset($headerRight)
                        <div class="hidden sm:block">{{ $headerRight }}</div>
                    @endisset

                    {{-- Identitas Petugas & Tombol Keluar --}}
                    <div class="flex items-center gap-2.5 border-s border-slate-200 ps-3 dark:border-slate-800">
                        <div class="hidden text-right leading-tight md:block">
                            <p class="text-xs font-bold text-slate-800 dark:text-slate-100">{{ $user?->name }}</p>
                            <p class="text-[11px] text-slate-500">{{ $isAdmin ? 'Admin Koperasi' : 'Kasir' }}</p>
                        </div>
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-900 text-xs font-bold text-white dark:bg-brand-500 dark:text-brand-950">
                            {{ $initials ?: 'KM' }}
                        </span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                title="Keluar"
                                aria-label="Keluar"
                                class="inline-flex size-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-red-50 hover:text-red-600 dark:text-slate-400 dark:hover:bg-red-950/40 dark:hover:text-red-400"
                            >
                                <svg class="size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-7xl flex-1 p-4 lg:p-7">
                @if (session('status'))
                    <div class="mb-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
                        <span>{{ session('status') }}</span>
                    </div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
    @fluxScripts
</body>
</html>