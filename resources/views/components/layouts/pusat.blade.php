{{--
============================================================================
LAYOUT PORTAL ADMIN PUSAT — SIKOPMAS (Modern Tactical Minimalist)
============================================================================
Fungsi:
  Kerangka tata letak elegan & minim teks untuk Super Admin Pusat yang 100%
  selaras secara visual dengan Portal Koperasi dan Portal Pelanggan.

Korelasi:
  - Digunakan oleh seluruh view pembungkus pada `app/Modules/Pusat/resources/views/pusat/*`
    dan `app/Modules/Reporting/resources/views/pusat/dashboard.blade.php`.
  - Seluruh tautan terhubung 1:1 dengan `routes/pusat.php`.
============================================================================
--}}

@props(['title' => 'Dashboard Nasional'])

@php
    $user = auth('web')->user();
    $initials = collect(explode(' ', trim((string) ($user?->name ?? 'SA'))))
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');

    $activeUnitCount = \App\Models\Koperasi::query()->where('status', 'active')->count();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head', ['title' => $title.' — Portal Pusat'])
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

        {{-- Sidebar Navigasi Pusat --}}
        <aside
            :class="open ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-30 flex w-64 shrink-0 transform flex-col border-r border-slate-200/80 bg-sidebar px-3.5 py-5 transition-transform duration-200 lg:static lg:translate-x-0 dark:border-slate-800 dark:bg-slate-900"
        >
            {{-- Merek SIKOPMAS --}}
            <div class="flex items-center justify-between px-2">
                <a href="{{ route('pusat.dashboard') }}" class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-brand-900 text-white shadow-xs dark:bg-brand-500 dark:text-brand-950">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 4v5c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V7l7-4z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 12l1.75 1.75L14.75 10" />
                        </svg>
                    </span>
                    <div class="leading-tight">
                        <span class="block text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">SIKOPMAS</span>
                        <span class="inline-block rounded-md bg-brand-900 px-1.5 py-0.5 text-[10px] font-bold tracking-wider text-white dark:bg-brand-500 dark:text-brand-950">
                            PUSAT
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

            {{-- Kartu Ringkas Jaringan Nasional --}}
            <div class="mt-5 rounded-xl border border-slate-200/80 bg-white/90 p-3 shadow-2xs dark:border-slate-800 dark:bg-slate-800/70">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Jaringan Nasional</span>
                    <span class="size-2 rounded-full bg-emerald-500"></span>
                </div>
                <p class="mt-1 text-sm font-bold text-slate-900 tabular-nums dark:text-white">{{ $activeUnitCount }} Unit Aktif</p>
                <a
                    href="{{ route('customer.landing') }}"
                    target="_blank"
                    class="mt-1 inline-flex items-center gap-1 font-mono text-[11px] font-medium text-brand-700 hover:text-brand-900 dark:text-brand-400"
                >
                    <span>Portal Pelanggan</span>
                    <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                    </svg>
                </a>
            </div>

            {{-- Navigasi Utama Pusat --}}
            <nav class="mt-5 flex flex-1 flex-col gap-1 overflow-y-auto text-sm">
                <a
                    href="{{ route('pusat.dashboard') }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('pusat.dashboard'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('pusat.dashboard'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('pusat.dashboard') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                    </svg>
                    <span>Dashboard</span>
                </a>

                <a
                    href="{{ route('pusat.koperasi.index') }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('pusat.koperasi.*'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('pusat.koperasi.*'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('pusat.koperasi.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                    </svg>
                    <span>Unit Koperasi</span>
                </a>

                <a
                    href="{{ route('pusat.governance.index') }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('pusat.governance.*'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('pusat.governance.*'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('pusat.governance.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Tata Kelola</span>
                </a>

                <a
                    href="{{ route('pusat.reports.index') }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('pusat.reports.*'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('pusat.reports.*'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('pusat.reports.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                    </svg>
                    <span>Laporan</span>
                </a>

                <a
                    href="{{ route('pusat.audit-logs.index') }}"
                    @class([
                        'flex min-h-11 items-center gap-3 rounded-xl px-3 transition',
                        'bg-white font-semibold text-brand-900 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:text-white dark:ring-slate-700' => request()->routeIs('pusat.audit-logs.*'),
                        'font-medium text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800/60' => ! request()->routeIs('pusat.audit-logs.*'),
                    ])
                >
                    <svg class="size-[18px] shrink-0 {{ request()->routeIs('pusat.audit-logs.*') ? 'text-brand-600 dark:text-brand-400' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                    </svg>
                    <span>Audit Log</span>
                </a>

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

            {{-- Status Ringkas --}}
            <div class="mt-4 rounded-xl border border-slate-200/70 bg-white/75 px-3 py-2.5 text-[11px] dark:border-slate-800 dark:bg-slate-800/50">
                <div class="flex items-center justify-between">
                    <span class="flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-200">
                        <span class="size-2 rounded-full bg-emerald-500"></span>
                        Konsolidasi Aktif
                    </span>
                    <span class="font-mono text-slate-500">WIB</span>
                </div>
            </div>
        </aside>

        {{-- Area Konten Utama --}}
        <div class="flex min-w-0 flex-1 flex-col">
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
                </div>

                <div class="flex items-center gap-3">
                    @isset($headerRight)
                        <div class="hidden sm:block">{{ $headerRight }}</div>
                    @endisset

                    <div class="flex items-center gap-2.5 border-s border-slate-200 ps-3 dark:border-slate-800">
                        <div class="hidden text-right leading-tight md:block">
                            <p class="text-xs font-bold text-slate-800 dark:text-slate-100">{{ $user?->name }}</p>
                            <p class="text-[11px] text-slate-500">Super Admin</p>
                        </div>
                        <span class="flex size-9 items-center justify-center rounded-full bg-brand-900 text-xs font-bold text-white dark:bg-brand-500 dark:text-brand-950">
                            {{ $initials ?: 'SA' }}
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