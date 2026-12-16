{{--
============================================================================
HALAMAN MASUK STAF INTERNAL (/login — Super Admin, Admin Koperasi, & Kasir)
============================================================================
Fungsi:
  Formulir autentikasi guard `web` yang minimalis, menggunakan warna primer
  `brand-900`, dan menyediakan pintasan jelas ke halaman masuk Pelanggan.
============================================================================
--}}

<x-layouts::auth title="Masuk Staf">
    <div class="flex flex-col gap-5">
        <div class="text-center">
            <h1 class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Masuk Staf</h1>
            <p class="mt-0.5 text-xs text-slate-500">Admin Pusat, Admin Koperasi, &amp; Kasir</p>
        </div>

        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
            @csrf

            <flux:input
                name="email"
                label="Surel"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="nama@koperasi.id"
            />

            <div class="relative">
                <flux:input
                    name="password"
                    label="Kata Sandi"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="••••••••"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="absolute end-0 top-0 text-xs" :href="route('password.request')" wire:navigate>
                        Lupa sandi?
                    </flux:link>
                @endif
            </div>

            <flux:checkbox name="remember" label="Ingat sesi saya" :checked="old('remember')" />

            <flux:button variant="primary" type="submit" class="mt-1 w-full" data-test="login-button">
                Masuk
            </flux:button>
        </form>

        @if (Route::has('customer.login'))
            <div class="border-t border-slate-100 pt-4 text-center text-xs text-slate-500 dark:border-slate-800">
                Anggota / Pelanggan?
                <a href="{{ route('customer.login') }}" class="font-semibold text-brand-800 hover:underline dark:text-brand-400">
                    Masuk di sini →
                </a>
            </div>
        @endif
    </div>
</x-layouts::auth>