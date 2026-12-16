{{--
============================================================================
HALAMAN BERANDA PORTAL PELANGGAN — PILIH UNIT KOPERASI (UC-01 — SIKOPMAS)
============================================================================
Fungsi:
  Halaman pembuka Portal Pelanggan bergaya minimalis untuk mencari dan memilih
  unit koperasi berstatus aktif (`status = 'active'`).

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerLandingController`
  - Rute       : `GET /` (`customer.landing`) pada `routes/customer.php`
  - Tujuan     : `customer.catalog.show` (`/k/{koperasi:slug}`)
============================================================================
--}}

@php
    $hasCatalogRoute = \Illuminate\Support\Facades\Route::has('customer.catalog.show');
@endphp

<x-layouts.customer title="Pilih Unit Koperasi">
    {{-- Hero Minimalis & Pencarian Satuan --}}
    <section class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-6 shadow-2xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <div class="max-w-xl">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-[11px] font-bold tracking-wide text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">
                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                Pick-up Loket · QRIS Xendit
            </span>
            <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl dark:text-white">
                Pilih Unit Koperasi
            </h1>
            <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                Belanja kebutuhan harian dari satuan Anda dan ambil langsung di loket.
            </p>
        </div>

        <form method="GET" action="{{ route('customer.landing') }}" class="mt-6 flex flex-col gap-2.5 sm:flex-row">
            <div class="relative flex-1">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari nama unit atau alamat…"
                    class="min-h-11 w-full rounded-xl border border-slate-200 bg-canvas pl-10 pr-4 text-sm text-slate-900 placeholder-slate-400 transition focus:border-brand-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-900/10 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                />
            </div>

            <div class="flex gap-2">
                <x-button type="submit">Cari</x-button>
                @if ($search !== '')
                    <a
                        href="{{ route('customer.landing') }}"
                        class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </section>

    {{-- Grid Daftar Unit Koperasi Aktif --}}
    <section class="mt-7">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                Unit Aktif
                <span class="ms-1 font-normal text-slate-400 tabular-nums">({{ $koperasis->count() }})</span>
            </h2>
            @if ($search !== '')
                <p class="text-xs text-slate-500">Hasil: <strong class="text-slate-800 dark:text-slate-200">"{{ $search }}"</strong></p>
            @endif
        </div>

        @if ($koperasis->isEmpty())
            <x-empty-state
                title="Unit koperasi tidak ditemukan"
                description="{{ $search !== '' ? 'Coba kata kunci lain atau reset pencarian.' : 'Belum ada unit koperasi aktif saat ini.' }}"
            />
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($koperasis as $koperasi)
                    <article class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs transition hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-brand-700">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-base font-bold tracking-tight text-slate-900 dark:text-white">{{ $koperasi->name }}</h3>
                                <x-status-badge status="active">Buka</x-status-badge>
                            </div>

                            <p class="mt-1.5 line-clamp-2 text-xs text-slate-500 dark:text-slate-400">{{ $koperasi->address }}</p>

                            <dl class="mt-4 space-y-1.5 border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
                                <div class="flex justify-between">
                                    <dt class="text-slate-400">Jam Layanan</dt>
                                    <dd class="font-mono font-semibold text-slate-800 tabular-nums dark:text-slate-200">
                                        {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }} WIB
                                    </dd>
                                </div>
                                <div class="flex justify-between">
                                    <dt class="text-slate-400">Katalog</dt>
                                    <dd class="font-semibold text-slate-800 tabular-nums dark:text-slate-200">
                                        {{ (int) $koperasi->available_products_count }} produk
                                    </dd>
                                </div>
                                @if ($koperasi->phone)
                                    <div class="flex justify-between">
                                        <dt class="text-slate-400">Telepon</dt>
                                        <dd class="font-mono text-slate-600 dark:text-slate-300">{{ $koperasi->phone }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </div>

                        <div class="mt-5">
                            @if ($hasCatalogRoute)
                                <a
                                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasi->slug]) }}"
                                    class="flex min-h-10 w-full items-center justify-center rounded-xl bg-brand-900 px-4 text-xs font-bold text-white shadow-2xs transition hover:bg-brand-800 dark:bg-brand-500 dark:text-brand-950"
                                >
                                    Lihat Katalog →
                                </a>
                            @else
                                <span class="flex min-h-10 w-full items-center justify-center rounded-xl border border-dashed border-slate-200 px-4 text-xs font-medium text-slate-400 dark:border-slate-700">
                                    Katalog Segera Tersedia
                                </span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</x-layouts.customer>