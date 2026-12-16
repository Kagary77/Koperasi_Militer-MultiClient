{{-- Komponen Lencana Status Minimalis Beraksen Titik (Modern Tactical Pill) --}}
@props(['status' => 'default'])

@php
$styles = [
    'active' => [
        'wrap' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/50 dark:text-emerald-300 dark:ring-emerald-500/30',
        'dot' => 'bg-emerald-500',
    ],
    'pending' => [
        'wrap' => 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-500/30',
        'dot' => 'bg-amber-500',
    ],
    'inactive' => [
        'wrap' => 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/20 dark:bg-red-950/50 dark:text-red-300 dark:ring-red-500/30',
        'dot' => 'bg-red-500',
    ],
    'default' => [
        'wrap' => 'bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-500/15 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
        'dot' => 'bg-slate-400',
    ],
];
$selected = $styles[$status] ?? $styles['default'];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold tracking-wide', $selected['wrap']]) }}>
    <span class="size-1.5 shrink-0 rounded-full {{ $selected['dot'] }}"></span>
    <span>{{ $slot }}</span>
</span>