{{--
============================================================================
LAYOUT PORTAL KOPERASI (resources/views/components/layouts/koperasi.blade.php)
============================================================================
Fungsi:
  Kerangka tata letak utama (sidebar responsif berbasis peran Admin/Kasir,
  lencana antrean real-time, header, flash status, dan slot konten) untuk
  seluruh halaman operasional unit koperasi (`/koperasi/{slug}/...`).

Korelasi:
  - Digunakan oleh seluruh view pembungkus pada `resources/views/koperasi/*`
    dan `app/Modules/{Catalog,Pos,Ordering,Reporting}/resources/views/koperasi/*`.
  - Selaras dengan `components/layouts/pusat.blade.php` (termasuk tautan
    "Pengaturan & MFA" untuk Admin Koperasi dan target sentuh min-h-11 / 44px).
  - Menyertakan pintasan langsung ke Etalase Publik (`/k/{slug}`) di tab baru.
============================================================================
--}}

@props(['koperasi', 'title' => 'Dashboard'])

@php
    $user = auth('web')->user();
    $isAdmin = (bool) $user?->isAdminKoperasi();

    // Lencana penghitung antrean ringan untuk memudahkan pantauan petugas loket & admin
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
    @include('partials.head')
    <title>{{ $title }} — {{ $koperasi->name }}</title>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <div x-data="{ open: false }" class="flex min-h-screen">
        {{-- Sidebar Navigasi Utama Portal Koperasi --}}
        <aside
            :class="open ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-20 flex w-64 transform flex-col border-r border-slate-200 bg-white p-4 transition-transform duration-200 lg:static lg:translate-x-0 dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="mb-6 border-b border-slate-200 pb-4 dark:border-slate-800">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Portal Koperasi</p>
                <p class="mt-1 truncate text-base font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</p>
                @if (\Illuminate\Support\Facades\Route::has('customer.catalog.show'))
                    <a
                        href="{{ route('customer.catalog.show', ['koperasi' => $koperasi->slug]) }}"
                        target="_blank"
                        class="mt-1.5 inline-block font-mono text-[11px] text-slate-500 underline hover:text-slate-800 dark:hover:text-slate-200"
                    >
                        /k/{{ $koperasi->slug }} ↗
                    </a>
                @endif
            </div>

            <nav class="flex flex-1 flex-col gap-1 text-sm">
                <a
                    href="{{ route('koperasi.dashboard', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.dashboard'),
                        'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.dashboard'),
                    ])
                >
                    Dashboard
                </a>

                <a
                    href="{{ route('koperasi.pos.index', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.pos.index'),
                        'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.pos.index'),
                    ])
                >
                    POS &amp; Shift Kasir
                </a>

                <a
                    href="{{ route('koperasi.orders.index', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center justify-between rounded-lg px-3 font-medium transition',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.orders.*'),
                        'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.orders.*'),
                    ])
                >
                    <span>Pesanan Online</span>
                    @if ($activeOrderBadge > 0)
                        <span class="rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-bold text-white">{{ $activeOrderBadge }}</span>
                    @endif
                </a>

                <a
                    href="{{ route('koperasi.products.index', ['koperasi' => $koperasi->slug]) }}"
                    @class([
                        'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.products.*'),
                        'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.products.*'),
                    ])
                >
                    Produk &amp; Stok
                </a>

                {{-- Menu Khusus Admin Koperasi --}}
                @if ($isAdmin)
                    <span class="mt-3 px-3 text-xs font-semibold uppercase tracking-wider text-slate-400">Manajemen</span>
                    <a
                        href="{{ route('koperasi.pos.voids', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center justify-between rounded-lg px-3 font-medium transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.pos.voids'),
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.pos.voids'),
                        ])
                    >
                        <span>Persetujuan Void</span>
                        @if ($pendingVoidBadge > 0)
                            <span class="rounded-full bg-red-600 px-2 py-0.5 text-[11px] font-bold text-white">{{ $pendingVoidBadge }}</span>
                        @endif
                    </a>
                    <a
                        href="{{ route('koperasi.employees.index', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.employees.*'),
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.employees.*'),
                        ])
                    >
                        Karyawan
                    </a>
                    <a
                        href="{{ route('koperasi.complaints.index', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center justify-between rounded-lg px-3 font-medium transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.complaints.*'),
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.complaints.*'),
                        ])
                    >
                        <span>Pengaduan</span>
                        @if ($openComplaintBadge > 0)
                            <span class="rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-bold text-white">{{ $openComplaintBadge }}</span>
                        @endif
                    </a>
                    <a
                        href="{{ route('koperasi.reports.index', ['koperasi' => $koperasi->slug]) }}"
                        @class([
                            'flex min-h-11 items-center rounded-lg px-3 font-medium transition',
                            'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs('koperasi.reports.*'),
                            'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs('koperasi.reports.*'),
                        ])
                    >
                        Laporan Penjualan
                    </a>
                @endif

                {{-- Pengaturan Profil & 2FA / MFA Staf --}}
                @if (\Illuminate\Support\Facades\Route::has('profile.edit'))
                    <span class="mt-3 px-3 text-xs font-semibold uppercase tracking-wider text-slate-400">Akun</span>
                    <a
                        href="{{ route('profile.edit') }}"
                        class="flex min-h-11 items-center rounded-lg px-3 font-medium text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Pengaturan &amp; MFA
                    </a>
                @endif
            </nav>

            {{-- Identitas Petugas & Tombol Keluar --}}
            <div class="mt-4 border-t border-slate-200 pt-4 text-xs dark:border-slate-800">
                <p class="font-semibold text-slate-800 dark:text-slate-100">{{ $user?->name }}</p>
                <p class="text-slate-500">{{ $isAdmin ? 'Admin Koperasi' : 'Kasir' }}</p>
                <form method="POST" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button
                        type="submit"
                        class="flex min-h-11 w-full items-center justify-center rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Keluar
                    </button>
                </form>
            </div>
        </aside>

        {{-- Area Konten Utama --}}
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex min-h-16 items-center gap-3 border-b border-slate-200 bg-white px-4 lg:px-6 dark:border-slate-800 dark:bg-slate-900">
                <button
                    type="button"
                    @click="open = !open"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-200 lg:hidden dark:border-slate-700"
                    aria-label="Toggle navigasi"
                >
                    ☰
                </button>
                <span class="text-base font-semibold">{{ $title }}</span>
                @isset($headerRight)
                    <div class="ms-auto">{{ $headerRight }}</div>
                @endisset
            </header>

            <main class="flex-1 p-4 lg:p-6">
                @if (session('status'))
                    <div class="mb-4 rounded-lg bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                        {{ session('status') }}
                    </div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
    @fluxScripts
</body>
</html>