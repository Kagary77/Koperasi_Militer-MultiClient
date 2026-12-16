{{--
============================================================================
LAYOUT PORTAL PELANGGAN — SIKOPMAS (Modern Tactical Minimalist)
============================================================================
Fungsi:
  Kerangka antarmuka mobile-first yang bersih & elegan untuk seluruh halaman
  Portal Pelanggan (guard `customer`), selaras penuh dengan identitas visual
  Portal Koperasi dan Portal Pusat.

Korelasi:
  - Digunakan oleh `resources/views/customer/*` serta view pelanggan pada
    `app/Modules/{Catalog,Ordering}/resources/views/customer/*`.
  - Membaca sesi khusus guard `customer` (`auth('customer')->user()`).
============================================================================
--}}

@props(['title' => 'Portal Anggota'])

@php
    $customer = auth('customer')->user();
    $initials = $customer
        ? collect(explode(' ', trim((string) $customer->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('')
        : '';
    $unreadCount = $customer ? $customer->unreadNotifications()->count() : 0;
    $cartCount = $customer
        ? (int) \App\Models\CartItem::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->sum('quantity')
        : 0;
    $hasOrdersRoute = \Illuminate\Support\Facades\Route::has('customer.orders.index');
    $hasComplaintsRoute = \Illuminate\Support\Facades\Route::has('customer.complaints.index');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="flex min-h-screen flex-col bg-canvas text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    {{-- Header Navigasi Sticky --}}
    <header x-data="{ menuOpen: false }" class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/90">
        <div class="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-3 px-4">
            {{-- Merek SIKOPMAS --}}
            <a href="{{ route('customer.landing') }}" class="flex items-center gap-2.5">
                <span class="flex size-9 items-center justify-center rounded-xl bg-brand-900 text-white shadow-xs dark:bg-brand-500 dark:text-brand-950">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 4v5c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V7l7-4z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 12l1.75 1.75L14.75 10" />
                    </svg>
                </span>
                <div class="leading-tight">
                    <span class="block text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">SIKOPMAS</span>
                    <span class="text-[11px] font-medium text-slate-500">Koperasi Anggota</span>
                </div>
            </a>

            {{-- Navigasi Desktop Minimalis --}}
            <nav class="hidden items-center gap-1 text-sm md:flex">
                <a
                    href="{{ route('customer.landing') }}"
                    @class([
                        'flex min-h-10 items-center rounded-xl px-3.5 transition',
                        'bg-brand-50 font-semibold text-brand-900 dark:bg-brand-900/40 dark:text-brand-200' => request()->routeIs('customer.landing') || request()->routeIs('customer.catalog.*'),
                        'font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => ! (request()->routeIs('customer.landing') || request()->routeIs('customer.catalog.*')),
                    ])
                >
                    Koperasi
                </a>

                @if ($customer)
                    @if ($hasOrdersRoute)
                        <a
                            href="{{ route('customer.orders.index') }}"
                            @class([
                                'flex min-h-10 items-center rounded-xl px-3.5 transition',
                                'bg-brand-50 font-semibold text-brand-900 dark:bg-brand-900/40 dark:text-brand-200' => request()->routeIs('customer.orders.*'),
                                'font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => ! request()->routeIs('customer.orders.*'),
                            ])
                        >
                            Pesanan
                        </a>
                    @endif

                    @if ($hasComplaintsRoute)
                        <a
                            href="{{ route('customer.complaints.index') }}"
                            @class([
                                'flex min-h-10 items-center rounded-xl px-3.5 transition',
                                'bg-brand-50 font-semibold text-brand-900 dark:bg-brand-900/40 dark:text-brand-200' => request()->routeIs('customer.complaints.*'),
                                'font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => ! request()->routeIs('customer.complaints.*'),
                            ])
                        >
                            Pengaduan
                        </a>
                    @endif

                    <a
                        href="{{ route('customer.notifications.index') }}"
                        title="Notifikasi"
                        aria-label="Notifikasi"
                        @class([
                            'relative ms-1 inline-flex size-10 items-center justify-center rounded-xl transition',
                            'bg-brand-50 text-brand-900 dark:bg-brand-900/40 dark:text-brand-200' => request()->routeIs('customer.notifications.*'),
                            'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => ! request()->routeIs('customer.notifications.*'),
                        ])
                    >
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                        </svg>
                        @if ($unreadCount > 0)
                            <span class="absolute right-1.5 top-1.5 flex size-4 items-center justify-center rounded-full bg-red-600 text-[10px] font-bold text-white">{{ $unreadCount }}</span>
                        @endif
                    </a>

                    <div class="ms-2 flex items-center gap-2 border-s border-slate-200 ps-3 dark:border-slate-800">
                        <a
                            href="{{ route('customer.profile.edit') }}"
                            @class([
                                'flex min-h-10 items-center gap-2 rounded-xl px-2.5 transition',
                                'bg-brand-50 text-brand-900 dark:bg-brand-900/40 dark:text-brand-200' => request()->routeIs('customer.profile.*'),
                                'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('customer.profile.*'),
                            ])
                        >
                            <span class="flex size-8 items-center justify-center rounded-full bg-brand-900 text-[11px] font-bold text-white dark:bg-brand-500 dark:text-brand-950">
                                {{ $initials ?: 'AG' }}
                            </span>
                            <span class="text-xs font-semibold">{{ \Illuminate\Support\Str::limit($customer->name, 16) }}</span>
                        </a>

                        <form method="POST" action="{{ route('customer.logout') }}">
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
                @else
                    <div class="ms-2 flex items-center gap-2">
                        <a
                            href="{{ route('customer.login') }}"
                            class="flex min-h-10 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                        >
                            Masuk
                        </a>
                        <a
                            href="{{ route('customer.register') }}"
                            class="flex min-h-10 items-center rounded-xl bg-brand-900 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                        >
                            Daftar
                        </a>
                    </div>
                @endif
            </nav>

            {{-- Tombol Menu Mobile --}}
            <div class="flex items-center gap-2 md:hidden">
                @if ($customer && $cartCount > 0)
                    <span class="rounded-full bg-brand-900 px-2.5 py-1 text-xs font-bold text-white tabular-nums dark:bg-brand-500 dark:text-brand-950">
                        {{ $cartCount }} item
                    </span>
                @endif
                <button
                    type="button"
                    @click="menuOpen = !menuOpen"
                    class="inline-flex size-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300"
                    aria-label="Buka menu navigasi"
                >
                    <svg x-show="!menuOpen" class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                    <svg x-show="menuOpen" x-cloak class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Drawer Mobile --}}
        <div x-show="menuOpen" x-cloak class="border-t border-slate-200/80 bg-white px-4 py-3 md:hidden dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-1 text-sm">
                <a href="{{ route('customer.landing') }}" class="flex min-h-11 items-center rounded-xl px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                    Koperasi
                </a>

                @if ($customer)
                    @if ($hasOrdersRoute)
                        <a href="{{ route('customer.orders.index') }}" class="flex min-h-11 items-center rounded-xl px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                            Pesanan
                        </a>
                    @endif
                    @if ($hasComplaintsRoute)
                        <a href="{{ route('customer.complaints.index') }}" class="flex min-h-11 items-center rounded-xl px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                            Pengaduan
                        </a>
                    @endif
                    <a href="{{ route('customer.notifications.index') }}" class="flex min-h-11 items-center justify-between rounded-xl px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                        <span>Notifikasi</span>
                        @if ($unreadCount > 0)
                            <span class="rounded-full bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{{ $unreadCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('customer.profile.edit') }}" class="flex min-h-11 items-center rounded-xl px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                        Profil ({{ $customer->name }})
                    </a>
                    <form method="POST" action="{{ route('customer.logout') }}" class="mt-2 border-t border-slate-200 pt-2 dark:border-slate-800">
                        @csrf
                        <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-200 font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-200">
                            Keluar
                        </button>
                    </form>
                @else
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <a href="{{ route('customer.login') }}" class="flex min-h-11 items-center justify-center rounded-xl border border-slate-200 font-semibold dark:border-slate-700">
                            Masuk
                        </a>
                        <a href="{{ route('customer.register') }}" class="flex min-h-11 items-center justify-center rounded-xl bg-brand-900 font-semibold text-white dark:bg-brand-500 dark:text-brand-950">
                            Daftar
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </header>

    {{-- Pengingat Verifikasi Surel Ringkas --}}
    @if ($customer && ! $customer->hasVerifiedEmail() && ! request()->routeIs('customer.verification.*'))
        <div class="border-b border-amber-200 bg-amber-50/90 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
                <span>Surel <strong>{{ $customer->email }}</strong> belum terverifikasi.</span>
                <a href="{{ route('customer.verification.notice') }}" class="font-bold underline">Verifikasi Sekarang →</a>
            </div>
        </div>
    @endif

    {{-- Konten Utama --}}
    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:py-8">
        @if (session('status'))
            <div class="mb-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if (session('warning'))
            <div class="mb-5 flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-300">
                <span class="size-2 shrink-0 rounded-full bg-amber-500"></span>
                <span>{{ session('warning') }}</span>
            </div>
        @endif

        {{ $slot }}
    </main>

    {{-- Footer Minimalis --}}
    <footer class="border-t border-slate-200/80 bg-white/80 py-4 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900/80">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4">
            <p>&copy; {{ now()->year }} SIKOPMAS · Pembayaran QRIS Xendit</p>
            <a href="{{ route('login') }}" class="font-semibold text-brand-800 hover:underline dark:text-brand-400">
                Portal Staf →
            </a>
        </div>
    </footer>

    @fluxScripts
</body>
</html>