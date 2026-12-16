{{--
============================================================================
HALAMAN LUPA KATA SANDI PELANGGAN (guard `customer` — SIKOPMAS)
============================================================================
Fungsi:
  Meminta tautan reset kata sandi melalui broker `customers` (Email SMTP).

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAuthController@showForgotPassword / sendResetLink`
  - Rute aksi  : `POST /pelanggan/lupa-sandi` (`customer.password.email`)
============================================================================
--}}

<x-layouts.customer title="Lupa Sandi">
    <div class="mx-auto max-w-[25rem] rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-7 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-center">
            <h1 class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Lupa Kata Sandi</h1>
            <p class="mt-0.5 text-xs text-slate-500">Kami kirimkan tautan atur ulang ke surel Anda</p>
        </div>

        <form method="POST" action="{{ route('customer.password.email') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input
                    name="email"
                    label="Surel Terdaftar"
                    type="email"
                    value="{{ old('email') }}"
                    placeholder="nama@email.com"
                    autocomplete="email"
                    required
                    autofocus
                />
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <x-button type="submit" class="w-full">Kirim Tautan Reset</x-button>
        </form>

        <p class="mt-5 border-t border-slate-100 pt-4 text-center text-xs text-slate-500 dark:border-slate-800">
            <a href="{{ route('customer.login') }}" class="font-bold text-brand-800 hover:underline dark:text-brand-400">← Kembali ke Masuk</a>
        </p>
    </div>
</x-layouts.customer>