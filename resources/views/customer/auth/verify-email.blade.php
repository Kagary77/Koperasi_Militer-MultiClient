{{--
============================================================================
HALAMAN VERIFIKASI SUREL PELANGGAN (guard `customer` — SIKOPMAS)
============================================================================
Fungsi:
  Pemberitahuan verifikasi surel beserta tombol kirim ulang tautan verifikasi
  dan pintasan ubah alamat surel.

Korelasi:
  - Controller : `App\Http\Controllers\Customer\CustomerAuthController@showVerificationNotice`
  - Rute aksi  : `POST /pelanggan/verifikasi-surel/kirim-ulang` (`customer.verification.send`)
============================================================================
--}}

<x-layouts.customer title="Verifikasi Surel">
    <div class="mx-auto max-w-md rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-7 dark:border-slate-800 dark:bg-slate-900">
        <x-status-badge status="pending">Menunggu Verifikasi</x-status-badge>

        <h1 class="mt-3 text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Periksa Kotak Masuk</h1>
        <p class="mt-1.5 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
            Tautan verifikasi telah dikirim ke <strong class="font-mono text-slate-800 dark:text-slate-200">{{ $customer->email }}</strong>.
            Klik tautan tersebut (cek juga folder Spam) untuk mengaktifkan transaksi.
        </p>

        <div class="mt-5 flex flex-wrap items-center gap-2.5">
            <form method="POST" action="{{ route('customer.verification.send') }}">
                @csrf
                <x-button type="submit">Kirim Ulang Tautan</x-button>
            </form>

            <a
                href="{{ route('customer.profile.edit') }}"
                class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
            >
                Ubah Surel
            </a>
        </div>

        <form method="POST" action="{{ route('customer.logout') }}" class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
            @csrf
            <button type="submit" class="text-xs font-semibold text-slate-500 hover:text-slate-800 hover:underline dark:hover:text-slate-200">
                Keluar &amp; ganti akun
            </button>
        </form>
    </div>
</x-layouts.customer>