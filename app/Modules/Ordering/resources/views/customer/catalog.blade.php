<x-layouts.app>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $koperasi->name }}</h1>
            @if ($koperasi->address)
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $koperasi->address }}</p>
            @endif
        </div>

        <livewire:ordering::customer-catalog :koperasiId="$koperasi->id" :koperasiSlug="$koperasi->slug" />
    </div>
</x-layouts.app>