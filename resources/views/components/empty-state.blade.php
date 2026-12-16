{{-- Komponen Keadaan Kosong Minimalis SIKOPMAS --}}
@props(['title' => 'Belum ada data', 'description' => null])

<div {{ $attributes->class('flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-slate-200 bg-slate-50/60 px-6 py-10 text-center dark:border-slate-800 dark:bg-slate-900/40') }}>
    <span class="flex size-10 items-center justify-center rounded-xl bg-white text-slate-400 shadow-2xs ring-1 ring-slate-200/80 dark:bg-slate-800 dark:ring-slate-700">
        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
        </svg>
    </span>
    <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $title }}</p>
    @if ($description)
        <p class="max-w-sm text-xs text-slate-500 dark:text-slate-400">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="mt-2">{{ $action }}</div>
    @endisset
</div>