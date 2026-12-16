{{-- Komponen Tombol Terpadu SIKOPMAS (min-h-11 / 44px touch target) --}}
@props(['type' => 'button', 'variant' => 'primary'])

@php
$variants = [
    'primary' => 'bg-brand-900 text-white shadow-xs hover:bg-brand-800 active:bg-brand-950 dark:bg-brand-500 dark:text-brand-950 dark:hover:bg-brand-400',
    'secondary' => 'border border-slate-200 bg-white text-slate-700 shadow-2xs hover:bg-slate-50 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800',
    'danger' => 'bg-red-600 text-white shadow-xs hover:bg-red-700',
    'soft-danger' => 'border border-red-200/80 bg-red-50 text-red-700 hover:bg-red-100 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300 dark:hover:bg-red-950/70',
    'ghost' => 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800',
];
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->class([
        'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold tracking-tight transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-700/40 disabled:cursor-not-allowed disabled:opacity-50',
        $variants[$variant] ?? $variants['primary'],
    ]) }}
>
    {{ $slot }}
</button>