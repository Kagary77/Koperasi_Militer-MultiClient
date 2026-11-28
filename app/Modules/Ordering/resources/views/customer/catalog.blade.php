<x-layouts.customer :title="'Katalog — ' . $koperasi->name" :koperasi="$koperasi">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-extrabold">{{ $koperasi->name }}</h1>
            <p class="text-xs text-slate-500">{{ $koperasi->address }}</p>
        </div>
        <a
            href="{{ route('customer.landing') }}"
            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
        >
            ← Ganti Koperasi
        </a>
    </div>

    <livewire:ordering::customer-catalog :koperasi-id="$koperasi->id" :koperasi-slug="$koperasi->slug" />
</x-layouts.customer>