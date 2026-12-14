{{--
============================================================================
HALAMAN ATUR ULANG KATA SANDI PELANGGAN (resources/views/customer/auth/reset-password.blade.php)
============================================================================
Fungsi:
  Formulir penetapan kata sandi baru setelah pelanggan mengeklik tautan reset
  yang diterima melalui surel (`ResetCustomerPasswordNotification`).

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAuthController@showResetPassword / resetPassword
  - Rute aksi  : POST /pelanggan/reset-sandi (`customer.password.update`)
============================================================================
--}}

<x-layouts.customer title="Atur Ulang Kata Sandi">
    <div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <h1 class="text-xl font-extrabold text-slate-900 dark:text-white">Atur Ulang Kata Sandi</h1>
        <p class="mt-1 text-sm text-slate-500">Masukkan kata sandi baru minimal 8 karakter untuk akun pelanggan Anda.</p>

        <form method="POST" action="{{ route('customer.password.update') }}" class="mt-6 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}" />

            <div>
                <x-input
                    name="email"
                    label="Alamat Surel"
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
                    label="Kata Sandi Baru (Minimal 8 Karakter)"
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
                    label="Konfirmasi Kata Sandi Baru"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </div>

            <x-button type="submit" class="w-full">Simpan Kata Sandi Baru</x-button>
        </form>
    </div>
</x-layouts.customer>