{{--
============================================================================
HALAMAN PROFIL & KEAMANAN AKUN PELANGGAN (resources/views/customer/account/profile.blade.php)
============================================================================
Fungsi:
  Menyediakan dua formulir terpisah bagi pelanggan:
  1. Pembaruan identitas (nama, surel, nomor telepon opsional) beserta status
     verifikasi surel.
  2. Penggantian kata sandi akun secara aman.

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAccountController
  - Rute aksi  : PUT /pelanggan/profil (`customer.profile.update`) &
                 PUT /pelanggan/profil/sandi (`customer.profile.password`)
============================================================================
--}}

<x-layouts.customer title="Profil Akun Saya">
    <div class="mx-auto max-w-3xl space-y-6">
        {{-- Bagian 1: Informasi Profil Pelanggan --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-lg font-extrabold text-slate-900 dark:text-white">Profil Pelanggan</h1>
                    <p class="mt-0.5 text-xs text-slate-500">Perubahan alamat surel akan memerlukan verifikasi surel ulang via tautan email.</p>
                </div>

                @if ($customer->hasVerifiedEmail())
                    <x-status-badge status="active">SUREL TERVERIFIKASI</x-status-badge>
                @else
                    <x-status-badge status="pending">BELUM TERVERIFIKASI</x-status-badge>
                @endif
            </div>

            <form method="POST" action="{{ route('customer.profile.update') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <x-input name="name" label="Nama Lengkap" value="{{ old('name', $customer->name) }}" required />
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <x-input name="email" label="Alamat Surel" type="email" value="{{ old('email', $customer->email) }}" required />
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="phone" label="Nomor Telepon (Opsional)" type="tel" value="{{ old('phone', $customer->phone) }}" placeholder="08xxxxxxxxxx" />
                        @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-button type="submit">Simpan Profil</x-button>
                </div>
            </form>
        </section>

        {{-- Bagian 2: Ganti Kata Sandi --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Ubah Kata Sandi</h2>
            <p class="mt-0.5 text-xs text-slate-500">Gunakan kombinasi minimal 8 karakter untuk menjaga keamanan akun Anda.</p>

            <form method="POST" action="{{ route('customer.profile.password') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <x-input name="current_password" label="Kata Sandi Saat Ini" type="password" autocomplete="current-password" required />
                    @error('current_password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <x-input name="password" label="Kata Sandi Baru" type="password" autocomplete="new-password" required />
                        @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="password_confirmation" label="Konfirmasi Kata Sandi Baru" type="password" autocomplete="new-password" required />
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-button type="submit" variant="secondary">Perbarui Kata Sandi</x-button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.customer>