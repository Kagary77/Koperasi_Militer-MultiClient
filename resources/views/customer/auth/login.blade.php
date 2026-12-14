{{--
============================================================================
HALAMAN MASUK PELANGGAN (resources/views/customer/auth/login.blade.php)
============================================================================
Fungsi:
  Formulir autentikasi khusus anggota/pelanggan (guard `customer`) menggunakan
  alamat surel dan kata sandi, dilengkapi opsi ingat sesi serta tautan
  pendaftaran dan lupa kata sandi.

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAuthController@showLogin / login
  - Rute aksi  : POST /pelanggan/masuk (`customer.login.store`)
============================================================================
--}}

<x-layouts.customer title="Masuk Pelanggan">
    <div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <h1 class="text-xl font-extrabold text-slate-900 dark:text-white">Masuk ke Akun Pelanggan</h1>
        <p class="mt-1 text-sm text-slate-500">Gunakan alamat surel yang terdaftar untuk berbelanja di unit koperasi.</p>

        <form method="POST" action="{{ route('customer.login.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input
                    name="email"
                    label="Alamat Surel"
                    type="email"
                    value="{{ old('email') }}"
                    placeholder="anggota@email.com"
                    autocomplete="email"
                    required
                    autofocus
                />
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <div class="mb-1 flex items-center justify-between">
                    <label for="password" class="text-sm font-medium text-slate-700 dark:text-slate-200">Kata Sandi</label>
                    <a href="{{ route('customer.password.request') }}" class="text-xs font-semibold text-slate-600 underline hover:text-slate-900 dark:text-slate-400">
                        Lupa kata sandi?
                    </a>
                </div>
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm focus:border-slate-900 focus:outline-none dark:border-slate-600 dark:bg-slate-800"
                />
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <label class="inline-flex min-h-11 items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="rounded border-slate-300" />
                <span>Ingat sesi saya di perangkat ini</span>
            </label>

            <x-button type="submit" class="w-full">Masuk Sekarang</x-button>
        </form>

        <p class="mt-6 border-t border-slate-200 pt-4 text-center text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
            Belum memiliki akun pelanggan?
            <a href="{{ route('customer.register') }}" class="font-bold text-slate-900 underline dark:text-white">Daftar di sini</a>
        </p>
    </div>
</x-layouts.customer>