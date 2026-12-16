{{--
============================================================================
LAYOUT AUTH STAF — CARD (SIKOPMAS Modern Tactical Minimalist)
============================================================================
Fungsi:
  Alternatif layout kartu autentikasi internal yang konsisten 100% dengan
  `layouts/auth/simple.blade.php`.
============================================================================
--}}

@php
    $homeUrl = \Illuminate\Support\Facades\Route::has('customer.landing')
        ? route('customer.landing')
        : route('home');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
    <head>
        @include('partials.head', ['title' => $title ?? 'Masuk Staf'])
    </head>
    <body class="min-h-screen bg-canvas text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 px-4 py-10">
            <div class="flex w-full max-w-md flex-col gap-5">
                <a href="{{ $homeUrl }}" class="flex flex-col items-center gap-2.5 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-brand-900 text-white shadow-sm dark:bg-brand-500 dark:text-brand-950">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 4v5c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V7l7-4z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 12l1.75 1.75L14.75 10" />
                        </svg>
                    </span>
                    <span class="text-base font-extrabold tracking-tight text-slate-900 dark:text-white">SIKOPMAS</span>
                </a>

                <div class="rounded-2xl border border-slate-200/80 bg-white p-7 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>