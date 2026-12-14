{{--
============================================================================
HALAMAN REGISTRASI PELANGGAN (resources/views/customer/auth/register.blade.php)
============================================================================
Fungsi:
  Formulir pendaftaran mandiri anggota/pelanggan baru berbasis Email. Setelah
  mendaftar, sistem otomatis mengirimkan tautan verifikasi surel via SMTP
  (`VerifyCustomerEmailNotification`). Nomor telepon bersifat opsional.

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAuthController@showRegister / register
  - Rute aksi  : POST /pelanggan/daftar (`customer.register.store`)
============================================================================
--}}

<x-layouts.customer title="Daftar Akun Pelanggan">
    <div class="mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <h1 class="text-xl font-extrabold text-slate-900 dark:text-white">Daftar Akun Pelanggan</h1>
        <p class="mt-1 text-sm text-slate-500">Kami akan mengirimkan tautan verifikasi ke alamat surel Anda setelah pendaftaran.</p>

        <form method="POST" action="{{ route('customer.register.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input
                    name="name"
                    label="Nama Lengkap"
                    type="text"
                    value="{{ old('name') }}"
                    placeholder="Contoh: Serka Budi Santoso"
                    autocomplete="name"
                    required
                    autofocus
                />
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="email"
                    label="Alamat Surel Aktif"
                    type="email"
                    value="{{ old('email') }}"
                    placeholder="nama@email.com"
                    autocomplete="email"
                    required
                />
                @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="phone"
                    label="Nomor Telepon (Opsional)"
                    type="tel"
                    value="{{ old('phone') }}"
                    placeholder="08xxxxxxxxxx"
                    autocomplete="tel"
                />
                @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="password"
                    label="Kata Sandi (Minimal 8 Karakter)"
                    type="password"
                    autocomplete="new-password"
                    required
                />
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="password_confirmation"
                    label="Konfirmasi Kata Sandi"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </div>

            <x-button type="submit" class="w-full">Daftar &amp; Kirim Verifikasi Surel</x-button>
        </form>

        <p class="mt-6 border-t border-slate-200 pt-4 text-center text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
            Sudah punya akun?
            <a href="{{ route('customer.login') }}" class="font-bold text-slate-900 underline dark:text-white">Masuk di sini</a>
        </p>
    </div>
</x-layouts.customer>