{{--
============================================================================
HALAMAN LUPA KATA SANDI PELANGGAN (resources/views/customer/auth/forgot-password.blade.php)
============================================================================
Fungsi:
  Meminta pengiriman tautan pengaturan ulang kata sandi berbasis Email (SMTP)
  melalui broker `customers` (`ResetCustomerPasswordNotification`).

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAuthController@showForgotPassword / sendResetLink
  - Rute aksi  : POST /pelanggan/lupa-sandi (`customer.password.email`)
============================================================================
--}}

<x-layouts.customer title="Lupa Kata Sandi">
    <div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <h1 class="text-xl font-extrabold text-slate-900 dark:text-white">Lupa Kata Sandi?</h1>
        <p class="mt-1 text-sm text-slate-500">
            Masukkan alamat surel akun pelanggan Anda. Kami akan mengirimkan tautan untuk mengatur ulang kata sandi baru.
        </p>

        <form method="POST" action="{{ route('customer.password.email') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input
                    name="email"
                    label="Alamat Surel Terdaftar"
                    type="email"
                    value="{{ old('email') }}"
                    placeholder="nama@email.com"
                    autocomplete="email"
                    required
                    autofocus
                />
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <x-button type="submit" class="w-full">Kirim Tautan Atur Ulang Sandi</x-button>
        </form>

        <p class="mt-6 border-t border-slate-200 pt-4 text-center text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
            Ingat kata sandi Anda?
            <a href="{{ route('customer.login') }}" class="font-bold text-slate-900 underline dark:text-white">Kembali ke halaman masuk</a>
        </p>
    </div>
</x-layouts.customer>