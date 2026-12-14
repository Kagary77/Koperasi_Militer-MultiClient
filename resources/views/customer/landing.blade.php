{{--
============================================================================
HALAMAN BERANDA PORTAL PELANGGAN — PILIH UNIT KOPERASI (UC-01)
============================================================================
Fungsi:
  Menampilkan halaman pembuka Portal Pelanggan beserta pencarian dan daftar
  seluruh unit koperasi berstatus aktif (`status = 'active'`).

Korelasi:
  - Controller pemanggil : App\Http\Controllers\Customer\CustomerLandingController
  - Rute                 : GET / (`customer.landing`) pada routes/customer.php
  - Navigasi lanjut      : Mengarah ke rute etalase `customer.catalog.show`
                           segera setelah modul Catalog sisi pelanggan aktif (Tahap P2).
============================================================================
--}}

@php
    $hasCatalogRoute = \Illuminate\Support\Facades\Route::has('customer.catalog.show');
@endphp

<x-layouts.customer title="Pilih Unit Koperasi">
    {{-- Bagian Hero & Bilah Pencarian Satuan --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <div class="max-w-2xl">
            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                Belanja Online &amp; Ambil di Loket Koperasi
            </span>
            <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl dark:text-white">
                Pilih Unit Koperasi Satuan Anda
            </h1>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                Pesan kebutuhan pokok secara online, bayar praktis menggunakan QRIS Xendit, lalu ambil langsung di loket koperasi tanpa antre lama.
            </p>
        </div>

        <form method="GET" action="{{ route('customer.landing') }}" class="mt-6 flex flex-col gap-2 sm:flex-row">
            <input
                type="search"
                name="q"
                value="{{ $search }}"
                placeholder="Cari nama unit koperasi, satuan, atau alamat…"
                class="min-h-11 flex-1 rounded-lg border border-slate-300 bg-white px-4 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-700 dark:bg-slate-800"
            />
            <div class="flex gap-2">
                <x-button type="submit">Cari Koperasi</x-button>
                @if ($search !== '')
                    <a
                        href="{{ route('customer.landing') }}"
                        class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </section>

    {{-- Daftar Kartu Unit Koperasi Aktif --}}
    <section class="mt-8">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                Unit Koperasi Aktif ({{ $koperasis->count() }})
            </h2>
            @if ($search !== '')
                <p class="text-xs text-slate-500">Menampilkan hasil pencarian: <strong>"{{ $search }}"</strong></p>
            @endif
        </div>

        @if ($koperasis->isEmpty())
            <div class="rounded-xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
                <x-empty-state
                    title="Unit koperasi belum ditemukan"
                    description="{{ $search !== '' ? 'Coba kata kunci pencarian lain atau reset filter pencarian.' : 'Belum ada unit koperasi aktif yang terdaftar saat ini.' }}"
                />
            </div>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($koperasis as $koperasi)
                    <article class="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-5 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</h3>
                                <x-status-badge status="active">BUKA</x-status-badge>
                            </div>

                            <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ $koperasi->address }}</p>

                            <dl class="mt-4 space-y-1.5 border-t border-slate-100 pt-3 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-400">
                                <div class="flex justify-between">
                                    <dt>Jam Operasional</dt>
                                    <dd class="font-mono font-semibold text-slate-800 dark:text-slate-200">
                                        {{ substr((string) $koperasi->open_time, 0, 5) }}–{{ substr((string) $koperasi->close_time, 0, 5) }} WIB
                                    </dd>
                                </div>
                                <div class="flex justify-between">
                                    <dt>Produk Tersedia</dt>
                                    <dd class="font-semibold text-slate-800 dark:text-slate-200">
                                        {{ (int) $koperasi->available_products_count }} item
                                    </dd>
                                </div>
                                @if ($koperasi->phone)
                                    <div class="flex justify-between">
                                        <dt>Kontak Satuan</dt>
                                        <dd class="font-mono">{{ $koperasi->phone }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </div>

                        <div class="mt-5">
                            @if ($hasCatalogRoute)
                                <a
                                    href="{{ route('customer.catalog.show', ['koperasi' => $koperasi->slug]) }}"
                                    class="flex min-h-11 w-full items-center justify-center rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                                >
                                    Lihat Katalog Produk →
                                </a>
                            @else
                                <span class="flex min-h-11 w-full items-center justify-center rounded-lg border border-dashed border-slate-300 px-4 text-xs font-medium text-slate-500 dark:border-slate-700">
                                    Etalase Katalog Segera Aktif (Tahap P2)
                                </span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</x-layouts.customer>