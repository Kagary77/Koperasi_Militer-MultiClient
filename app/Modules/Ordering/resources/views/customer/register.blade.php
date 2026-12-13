@'
<x-layouts.customer title="Daftar Anggota">
    <section class="mx-auto my-4 max-w-md rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:my-8 sm:p-8 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Daftar Akun Anggota Baru</h1>
            <p class="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                Nomor WhatsApp digunakan untuk pemberitahuan status pesanan dan ketersediaan barang.
            </p>
        </div>

        <form method="POST" action="{{ route('customer.register.store') }}" class="mt-6 space-y-5">
            @csrf

            <div>
                <x-input name="name" label="Nama Lengkap" :value="old('name')" required autofocus />
                @error('name')
                    <p class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <x-input name="email" label="Surel" type="email" :value="old('email')" required />
                @error('email')
                    <p class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <x-input name="phone" label="Nomor WhatsApp" type="tel" :value="old('phone')" placeholder="0812xxxxxxxx" required />
                @error('phone')
                    <p class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <x-input name="password" label="Kata Sandi (min. 8 karakter)" type="password" required />
                @error('password')
                    <p class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <x-input name="password_confirmation" label="Konfirmasi Kata Sandi" type="password" required />
            </div>

            <div class="pt-1">
                <x-button type="submit" class="min-h-11 w-full justify-center text-sm font-semibold">Daftar Sekarang</x-button>
            </div>
        </form>

        <p class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
            Sudah punya akun?
            <a href="{{ route('customer.login') }}" class="font-semibold text-slate-900 underline underline-offset-4 hover:text-slate-700 dark:text-white dark:hover:text-slate-200">
                Masuk
            </a>
        </p>
    </section>
</x-layouts.customer>
'@ | Set-Content -Path "app\Modules\Ordering\resources\views\customer\register.blade.php" -Encoding UTF8