{{--
============================================================================
HALAMAN PROFIL & KEAMANAN AKUN PELANGGAN (SIKOPMAS)
============================================================================
Fungsi:
  Pengelolaan identitas pelanggan (nama, surel, telepon opsional) dan ganti
  kata sandi dengan antarmuka minimalis. Perubahan surel otomatis memicu ulang
  verifikasi surel melalui `CustomerAccountController@updateProfile`.

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAccountController`
  - Rute aksi  : `customer.profile.update` & `customer.profile.password`
============================================================================
--}}

<x-layouts.customer title="Profil Saya">
    <div class="mx-auto max-w-2xl space-y-6">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">Profil Akun</h1>
            <p class="mt-0.5 text-xs text-slate-500">Identitas anggota &amp; keamanan sandi</p>
        </div>

        {{-- Bagian 1: Identitas Pelanggan --}}
        <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3.5 dark:border-slate-800">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Data Diri</h2>

                @if ($customer->hasVerifiedEmail())
                    <x-status-badge status="active">Terverifikasi</x-status-badge>
                @else
                    <x-status-badge status="pending">Belum Verifikasi</x-status-badge>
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
                        <x-input name="email" label="Surel" type="email" value="{{ old('email', $customer->email) }}" required />
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="phone" label="Telepon (Opsional)" type="tel" value="{{ old('phone', $customer->phone) }}" placeholder="08xxxxxxxxxx" />
                        @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <p class="text-[11px] text-slate-400">Mengubah surel akan mengirim tautan verifikasi baru ke alamat tersebut.</p>

                <div class="flex justify-end">
                    <x-button type="submit">Simpan Profil</x-button>
                </div>
            </form>
        </section>

        {{-- Bagian 2: Ubah Kata Sandi --}}
        <section class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="border-b border-slate-100 pb-3.5 text-sm font-bold text-slate-900 dark:border-slate-800 dark:text-white">Ubah Kata Sandi</h2>

            <form method="POST" action="{{ route('customer.profile.password') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <x-input name="current_password" label="Sandi Saat Ini" type="password" autocomplete="current-password" required />
                    @error('current_password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <x-input name="password" label="Sandi Baru (min. 8)" type="password" autocomplete="new-password" required />
                        @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="password_confirmation" label="Konfirmasi Sandi Baru" type="password" autocomplete="new-password" required />
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-button type="submit" variant="secondary">Perbarui Sandi</x-button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.customer>