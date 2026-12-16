{{--
============================================================================
HALAMAN MASUK PELANGGAN (guard `customer` — SIKOPMAS)
============================================================================
Fungsi:
  Formulir masuk anggota/pelanggan berbasis surel & kata sandi dengan desain
  kartu minimalis yang seragam dengan halaman masuk staf.

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAuthController@showLogin / login`
  - Rute aksi  : `POST /pelanggan/masuk` (`customer.login.store`)
============================================================================
--}}

<x-layouts.customer title="Masuk">
    <div class="mx-auto max-w-[25rem] rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-7 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-center">
            <h1 class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Masuk Pelanggan</h1>
            <p class="mt-0.5 text-xs text-slate-500">Gunakan akun surel terdaftar Anda</p>
        </div>

        <form method="POST" action="{{ route('customer.login.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input
                    name="email"
                    label="Surel"
                    type="email"
                    value="{{ old('email') }}"
                    placeholder="anggota@email.com"
                    autocomplete="email"
                    required
                    autofocus
                />
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between">
                    <label for="password" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Kata Sandi</label>
                    <a href="{{ route('customer.password.request') }}" class="text-xs font-semibold text-brand-800 hover:underline dark:text-brand-400">
                        Lupa sandi?
                    </a>
                </div>
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    placeholder="••••••••"
                    required
                    class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm text-slate-900 transition focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-900/10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                />
                @error('password') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <label class="inline-flex min-h-9 items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-300">
                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="rounded border-slate-300 text-brand-900" />
                <span>Ingat sesi saya</span>
            </label>

            <x-button type="submit" class="w-full">Masuk</x-button>
        </form>

        <p class="mt-5 border-t border-slate-100 pt-4 text-center text-xs text-slate-500 dark:border-slate-800">
            Belum punya akun?
            <a href="{{ route('customer.register') }}" class="font-bold text-brand-800 hover:underline dark:text-brand-400">Daftar →</a>
        </p>
    </div>
</x-layouts.customer>