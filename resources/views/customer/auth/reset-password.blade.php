{{--
============================================================================
HALAMAN ATUR ULANG KATA SANDI PELANGGAN (guard `customer` — SIKOPMAS)
============================================================================
Fungsi:
  Menetapkan kata sandi baru setelah pelanggan membuka tautan reset dari surel.

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAuthController@showResetPassword / resetPassword`
  - Rute aksi  : `POST /pelanggan/reset-sandi` (`customer.password.update`)
============================================================================
--}}

<x-layouts.customer title="Atur Ulang Sandi">
    <div class="mx-auto max-w-[25rem] rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-7 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-center">
            <h1 class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Atur Ulang Sandi</h1>
            <p class="mt-0.5 text-xs text-slate-500">Masukkan kata sandi baru minimal 8 karakter</p>
        </div>

        <form method="POST" action="{{ route('customer.password.update') }}" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}" />

            <div>
                <x-input
                    name="email"
                    label="Surel"
                    type="email"
                    value="{{ old('email', $email) }}"
                    autocomplete="email"
                    required
                />
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="password"
                    label="Kata Sandi Baru"
                    type="password"
                    autocomplete="new-password"
                    required
                    autofocus
                />
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="password_confirmation"
                    label="Konfirmasi Sandi Baru"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </div>

            <x-button type="submit" class="w-full">Simpan Sandi Baru</x-button>
        </form>
    </div>
</x-layouts.customer>