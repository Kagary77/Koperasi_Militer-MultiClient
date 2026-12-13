<x-layouts.customer title="Pilih Koperasi">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <div class="max-w-2xl">
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl dark:text-white">
                Belanja Sembako Koperasi Satuan
            </h1>
            <p class="mt-2.5 text-sm leading-relaxed text-slate-600 sm:text-base dark:text-slate-300">
                Pilih koperasi aktif di bawah ini untuk melihat katalog produk, memesan secara online dengan QRIS dinamis, dan mengambil pesanan di loket koperasi.
            </p>
        </div>

        <form method="GET" action="{{ route('customer.landing') }}" class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
            <input
                type="search"
                name="q"
                value="{{ $search }}"
                placeholder="Cari nama koperasi atau lokasi satuan..."
                class="min-h-11 min-w-[16rem] flex-1 rounded-xl border border-slate-300 bg-white px-4 text-sm text-slate-900 placeholder:text-slate-400 focus:border-slate-500 focus:outline-none dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:placeholder:text-slate-400"
            />
            <div class="flex items-center gap-2.5">
                <x-button type="submit" class="min-h-11 px-5">Cari Koperasi</x-button>
                @if ($search !== '')
                    <a
                        href="{{ route('customer.landing') }}"
                        class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 text-sm font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </section>

    <section class="mt-7 grid grid-cols-1 gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        @forelse ($koperasis as $koperasi)
            <article class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-slate-300 sm:p-6 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-700">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-base font-bold leading-snug text-slate-900 sm:text-lg dark:text-white">
                            {{ $koperasi->name }}
                        </h2>
                        <x-status-badge status="active">Aktif</x-status-badge>
                    </div>
                    <p class="mt-2.5 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                        {{ $koperasi->address }}
                    </p>
                    @if ($koperasi->phone)
                        <p class="mt-2 font-mono text-xs text-slate-500 dark:text-slate-400">
                            Telp: {{ $koperasi->phone }}
                        </p>
                    @endif
                </div>

                <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                    @if (Route::has('customer.catalog.index'))
                        <a
                            href="{{ route('customer.catalog.index', ['koperasi' => $koperasi->slug]) }}"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200"
                        >
                            Lihat Katalog Produk
                        </a>
                    @else
                        <span class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-200 px-4 text-xs font-medium text-slate-500 dark:border-slate-700">
                            Katalog Produk (Tahap P2)
                        </span>
                    @endif
                </div>
            </article>
        @empty
            <div class="col-span-full">
                <x-empty-state
                    title="Koperasi tidak ditemukan"
                    description="Tidak ada koperasi aktif yang cocok dengan pencarian Anda."
                />
            </div>
        @endforelse
    </section>
</x-layouts.customer>
