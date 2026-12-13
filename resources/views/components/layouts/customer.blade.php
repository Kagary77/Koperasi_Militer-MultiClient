<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Portal Pelanggan' }} - {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
            <a href="{{ route('customer.landing') }}" class="text-base font-extrabold tracking-tight text-slate-900 dark:text-white">
                {{ config('app.name', 'Koperasi') }}
            </a>

            <nav class="flex flex-wrap items-center gap-2 text-sm">
                @if (Route::has('customer.cart.index'))
                    <a href="{{ route('customer.cart.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 font-medium text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
                        Keranjang
                    </a>
                @endif
                @if (Route::has('customer.orders.index'))
                    <a href="{{ route('customer.orders.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 font-medium text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
                        Pesanan
                    </a>
                @endif
                @if (Route::has('customer.complaints.index'))
                    <a href="{{ route('customer.complaints.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 font-medium text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
                        Pengaduan
                    </a>
                @endif
                @if (Route::has('customer.notifications'))
                    <a href="{{ route('customer.notifications') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 font-medium text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
                        Notifikasi
                    </a>
                @endif
                @if (Route::has('customer.register'))
                    <a href="{{ route('customer.register') }}" class="inline-flex min-h-11 items-center rounded-lg bg-slate-900 px-3 font-semibold text-white hover:bg-slate-700 dark:bg-white dark:text-slate-900">
                        Daftar
                    </a>
                @endif
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200" role="status">
                {{ session('status') }}
            </div>
        @endif

        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
