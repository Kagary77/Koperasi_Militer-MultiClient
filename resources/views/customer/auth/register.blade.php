{{--
============================================================================
HALAMAN REGISTRASI PELANGGAN (guard `customer` — SIKOPMAS)
============================================================================
Fungsi:
  Pendaftaran mandiri anggota baru berbasis surel. Setelah registrasi, sistem
  otomatis mengirim tautan verifikasi surel via SMTP (`VerifyCustomerEmailNotification`).

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAuthController@showRegister / register`
  - Rute aksi  : `POST /pelanggan/daftar` (`customer.register.store`)
============================================================================
--}}

<x-layouts.customer title="Daftar Akun">
    <div class="mx-auto max-w-[26rem] rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-7 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-center">
            <h1 class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Daftar Akun Anggota</h1>
            <p class="mt-0.5 text-xs text-slate-500">Tautan verifikasi dikirim otomatis ke surel Anda</p>
        </div>

        <form method="POST" action="{{ route('customer.register.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <x-input
                    name="name"
                    label="Nama Lengkap"
                    type="text"
                    value="{{ old('name') }}"
                    placeholder="Serka Budi Santoso"
                    autocomplete="name"
                    required
                    autofocus
                />
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-input
                    name="email"
                    label="Surel Aktif"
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
                    label="Telepon (Opsional)"
                    type="tel"
                    value="{{ old('phone') }}"
                    placeholder="08xxxxxxxxxx"
                    autocomplete="tel"
                />
                @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <x-input
                        name="password"
                        label="Kata Sandi (min. 8)"
                        type="password"
                        autocomplete="new-password"
                        required
                    />
                    @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <x-input
                        name="password_confirmation"
                        label="Konfirmasi Sandi"
                        type="password"
                        autocomplete="new-password"
                        required
                    />
                </div>
            </div>

            <x-button type="submit" class="w-full">Daftar Sekarang</x-button>
        </form>

        <p class="mt-5 border-t border-slate-100 pt-4 text-center text-xs text-slate-500 dark:border-slate-800">
            Sudah punya akun?
            <a href="{{ route('customer.login') }}" class="font-bold text-brand-800 hover:underline dark:text-brand-400">Masuk →</a>
        </p>
    </div>
</x-layouts.customer>