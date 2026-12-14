{{--
============================================================================
HALAMAN PEMBERITAHUAN VERIFIKASI SUREL (resources/views/customer/auth/verify-email.blade.php)
============================================================================
Fungsi:
  Menampilkan instruksi pemeriksaan kotak masuk email serta tombol kirim ulang
  tautan verifikasi bagi pelanggan yang belum memverifikasi alamat surelnya.

Korelasi:
  - Controller : App\Http\Controllers\Customer\CustomerAuthController@showVerificationNotice
  - Rute aksi  : POST /pelanggan/verifikasi-surel/kirim-ulang (`customer.verification.send`)
  - Middleware : `customer.auth`
============================================================================
--}}

<x-layouts.customer title="Verifikasi Alamat Surel">
    <div class="mx-auto max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
            Menunggu Verifikasi Surel
        </span>

        <h1 class="mt-3 text-xl font-extrabold text-slate-900 dark:text-white">Periksa Kotak Masuk Surel Anda</h1>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
            Kami telah mengirimkan tautan verifikasi ke alamat surel
            <strong class="text-slate-900 dark:text-white">{{ $customer->email }}</strong>.
            Silakan klik tautan pada surel tersebut (cek juga folder Spam/Promosi) untuk mengaktifkan transaksi belanja koperasi.
        </p>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('customer.verification.send') }}">
                @csrf
                <x-button type="submit">Kirim Ulang Tautan Verifikasi</x-button>
            </form>

            <a
                href="{{ route('customer.profile.edit') }}"
                class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                Ubah Alamat Surel
            </a>
        </div>

        <form method="POST" action="{{ route('customer.logout') }}" class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
            @csrf
            <button type="submit" class="text-xs font-semibold text-slate-500 underline hover:text-slate-800 dark:hover:text-slate-200">
                Keluar dan masuk dengan akun lain
            </button>
        </form>
    </div>
</x-layouts.customer>