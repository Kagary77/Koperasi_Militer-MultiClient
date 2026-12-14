{{--
============================================================================
LAYOUT PORTAL PELANGGAN (resources/views/components/layouts/customer.blade.php)
============================================================================
Fungsi:
  Kerangka antarmuka mobile-first untuk seluruh halaman Portal Pelanggan:
  header sticky, navigasi responsif (desktop + drawer mobile), lencana jumlah
  notifikasi belum dibaca & item keranjang, spanduk pengingat verifikasi surel,
  pesan flash status/peringatan, serta footer dengan akses ke portal staf.

Korelasi:
  - Digunakan oleh seluruh view di `resources/views/customer/*` serta view
    pelanggan pada modul `Catalog` (Tahap P2) dan `Ordering` (Tahap P2–P4).
  - Membaca sesi autentikasi khusus guard `customer` (`auth('customer')->user()`),
    terpisah penuh dari guard `web` milik staf internal.
  - Menggunakan pengecekan `Route::has(...)` untuk menu Tahap P2–P4 (Pesanan,
    Pengaduan) agar aman dijalankan sejak Tahap P1B.
============================================================================
--}}

@props(['title' => 'Portal Pelanggan'])

@php
    $customer = auth('customer')->user();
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
    @include('partials.head')
    <title>{{ $title }} — {{ config('app.name', 'Koperasi Militer') }}</title>
</head>
<body class="flex min-h-screen flex-col bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    {{-- Header Navigasi Utama (Sticky Mobile-First) --}}
    <header x-data="{ menuOpen: false }" class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-3 px-4">
            {{-- Merek & Tautan Beranda --}}
            <a href="{{ route('customer.landing') }}" class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-900 text-xs font-extrabold text-white dark:bg-white dark:text-slate-900">
                    KM
                </span>
                <div class="leading-tight">
                    <p class="text-sm font-bold text-slate-900 dark:text-white">{{ config('app.name', 'Koperasi Militer') }}</p>
                    <p class="text-[11px] text-slate-500">Portal Belanja Anggota</p>
                </div>
            </a>

            {{-- Navigasi Desktop --}}
            <nav class="hidden items-center gap-1 text-sm md:flex">
                <a
                    href="{{ route('customer.landing') }}"
                    @class([
                        'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('customer.landing'),
                        'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('customer.landing'),
                    ])
                >
                    Unit Koperasi
                </a>

                @if ($customer)
                    @if ($hasOrdersRoute)
                        <a
                            href="{{ route('customer.orders.index') }}"
                            @class([
                                'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                                'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('customer.orders.*'),
                                'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('customer.orders.*'),
                            ])
                        >
                            Pesanan Saya
                        </a>
                    @endif

                    @if ($hasComplaintsRoute)
                        <a
                            href="{{ route('customer.complaints.index') }}"
                            @class([
                                'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                                'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('customer.complaints.*'),
                                'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('customer.complaints.*'),
                            ])
                        >
                            Pengaduan
                        </a>
                    @endif

                    <a
                        href="{{ route('customer.notifications.index') }}"
                        @class([
                            'flex min-h-11 items-center gap-1.5 rounded-lg px-3 font-medium transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('customer.notifications.*'),
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('customer.notifications.*'),
                        ])
                    >
                        <span>Notifikasi</span>
                        @if ($unreadCount > 0)
                            <span class="rounded-full bg-red-600 px-2 py-0.5 text-[11px] font-bold text-white">{{ $unreadCount }}</span>
                        @endif
                    </a>

                    <a
                        href="{{ route('customer.profile.edit') }}"
                        @class([
                            'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('customer.profile.*'),
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('customer.profile.*'),
                        ])
                    >
                        {{ \Illuminate\Support\Str::limit($customer->name, 18) }}
                    </a>

                    <form method="POST" action="{{ route('customer.logout') }}" class="ms-1">
                        @csrf
                        <button
                            type="submit"
                            class="flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                        >
                            Keluar
                        </button>
                    </form>
                @else
                    <a
                        href="{{ route('customer.login') }}"
                        class="flex min-h-11 items-center rounded-lg border border-slate-300 px-4 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Masuk
                    </a>
                    <a
                        href="{{ route('customer.register') }}"
                        class="flex min-h-11 items-center rounded-lg bg-slate-900 px-4 font-semibold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                    >
                        Daftar
                    </a>
                @endif
            </nav>

            {{-- Tombol Menu Mobile --}}
            <div class="flex items-center gap-2 md:hidden">
                @if ($customer && $cartCount > 0)
                    <span class="rounded-full bg-slate-900 px-2.5 py-1 text-xs font-bold text-white dark:bg-white dark:text-slate-900">
                        Keranjang: {{ $cartCount }}
                    </span>
                @endif
                <button
                    type="button"
                    @click="menuOpen = !menuOpen"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-300 text-base dark:border-slate-700"
                    aria-label="Buka menu navigasi"
                >
                    <span x-show="!menuOpen">☰</span>
                    <span x-show="menuOpen" x-cloak>✕</span>
                </button>
            </div>
        </div>

        {{-- Drawer Navigasi Mobile --}}
        <div x-show="menuOpen" x-cloak class="border-t border-slate-200 bg-white px-4 py-3 md:hidden dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-1 text-sm">
                <a href="{{ route('customer.landing') }}" class="flex min-h-11 items-center rounded-lg px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                    Unit Koperasi
                </a>

                @if ($customer)
                    @if ($hasOrdersRoute)
                        <a href="{{ route('customer.orders.index') }}" class="flex min-h-11 items-center rounded-lg px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                            Pesanan Saya
                        </a>
                    @endif
                    @if ($hasComplaintsRoute)
                        <a href="{{ route('customer.complaints.index') }}" class="flex min-h-11 items-center rounded-lg px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                            Pengaduan
                        </a>
                    @endif
                    <a href="{{ route('customer.notifications.index') }}" class="flex min-h-11 items-center justify-between rounded-lg px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                        <span>Notifikasi</span>
                        @if ($unreadCount > 0)
                            <span class="rounded-full bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{{ $unreadCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('customer.profile.edit') }}" class="flex min-h-11 items-center rounded-lg px-3 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
                        Profil ({{ $customer->name }})
                    </a>
                    <form method="POST" action="{{ route('customer.logout') }}" class="mt-2 border-t border-slate-200 pt-2 dark:border-slate-800">
                        @csrf
                        <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-lg border border-slate-300 font-semibold dark:border-slate-700">
                            Keluar
                        </button>
                    </form>
                @else
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <a href="{{ route('customer.login') }}" class="flex min-h-11 items-center justify-center rounded-lg border border-slate-300 font-semibold dark:border-slate-700">
                            Masuk
                        </a>
                        <a href="{{ route('customer.register') }}" class="flex min-h-11 items-center justify-center rounded-lg bg-slate-900 font-semibold text-white dark:bg-white dark:text-slate-900">
                            Daftar
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </header>

    {{-- Spanduk Pengingat Verifikasi Surel bagi Pelanggan yang Belum Terverifikasi --}}
    @if ($customer && ! $customer->hasVerifiedEmail() && ! request()->routeIs('customer.verification.*'))
        <div class="border-b border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
                <span>Alamat surel <strong>{{ $customer->email }}</strong> belum diverifikasi. Verifikasi diperlukan sebelum checkout.</span>
                <a href="{{ route('customer.verification.notice') }}" class="font-bold underline">Verifikasi Sekarang</a>
            </div>
        </div>
    @endif

    {{-- Area Konten Utama --}}
    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:py-8">
        @if (session('status'))
            <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                {{ session('status') }}
            </div>
        @endif

        @if (session('warning'))
            <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                {{ session('warning') }}
            </div>
        @endif

        {{ $slot }}
    </main>

    {{-- Footer Ringkas & Akses Portal Internal Staf --}}
    <footer class="border-t border-slate-200 bg-white py-5 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4">
            <p>&copy; {{ now()->year }} {{ config('app.name', 'Koperasi Militer') }}. Seluruh transaksi pembayaran diproses secara aman melalui QRIS Xendit.</p>
            <a href="{{ route('login') }}" class="font-semibold text-slate-700 underline hover:text-slate-900 dark:text-slate-300">
                Masuk Staf Koperasi / Pusat
            </a>
        </div>
    </footer>

    @fluxScripts
</body>
</html>