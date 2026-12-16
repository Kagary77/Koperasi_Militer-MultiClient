{{-- Komponen Input Formulir Terpadu SIKOPMAS --}}
@props(['name', 'label' => null, 'type' => 'text'])

<div class="flex flex-col gap-1.5">
    @if ($label)
        <label for="{{ $name }}" class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            {{ $label }}
        </label>
    @endif
    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        {{ $attributes->class('min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm text-slate-900 placeholder-slate-400 transition focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-900/10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-brand-500') }}
    />
</div>