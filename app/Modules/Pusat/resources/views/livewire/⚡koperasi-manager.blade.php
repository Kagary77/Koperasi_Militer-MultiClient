<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN UNIT KOPERASI (`pusat::koperasi-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka Super Admin Pusat untuk mendaftarkan unit koperasi baru beserta
 *   akun Admin Koperasi perdana, memperbarui profil/jam operasional/rekening/email,
 *   mengatur override kredensial Xendit per unit (opsional), serta mengubah status
 *   operasional (active <-> inactive).
 *
 * Korelasi:
 *   - Service domain : App\Modules\Pusat\Services\KoperasiManagementService
 *   - Model & Tabel  : App\Models\Koperasi (`koperasis`), App\Models\User (`users`)
 *   - Pembayaran     : Jika kolom override Xendit dibiarkan kosong, koperasi otomatis
 *                      memakai akun Xendit Sandbox terpusat dari .env (config/services.php).
 *   - Keamanan       : Otorisasi ulang Super Admin aktif pada `booted()`, dan nilai
 *                      rahasia Xendit tidak pernah ditampilkan kembali ke browser.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Models\User;
use App\Modules\Pusat\Services\KoperasiManagementService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    // Filter pencarian daftar koperasi
    public string $search = '';

    // ------------------------------------------------------------------------
    // State Form Pendaftaran Unit Koperasi & Admin Koperasi Perdana
    // ------------------------------------------------------------------------
    public bool $showCreateForm = false;

    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    public string $openTime = '08:00';

    public string $closeTime = '17:00';

    public string $bankName = '';

    public string $bankAccountNumber = '';

    // Override Xendit opsional (kosong = pakai akun Xendit Sandbox default di .env)
    public string $gatewayMerchantId = '';

    public string $xenditSecretKey = '';

    public string $xenditWebhookToken = '';

    // Data akun Admin Koperasi perdana
    public string $adminName = '';

    public string $adminEmail = '';

    public string $adminPassword = '';

    // ------------------------------------------------------------------------
    // State Form Edit Profil & Konfigurasi Xendit Koperasi Terpilih
    // ------------------------------------------------------------------------
    public ?int $editingId = null;

    public string $editName = '';

    public string $editAddress = '';

    public string $editPhone = '';

    public string $editEmail = '';

    public string $editOpenTime = '08:00';

    public string $editCloseTime = '17:00';

    public string $editBankName = '';

    public string $editBankAccountNumber = '';

    public string $editGatewayMerchantId = '';

    public string $editXenditSecretKey = '';

    public string $editXenditWebhookToken = '';

    public bool $resetCustomGateway = false;

    /**
     * Penjaga otorisasi sisi server di setiap siklus permintaan Livewire.
     * Mencegah akses langsung endpoint Livewire oleh peran selain Super Admin aktif.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
     * Daftar seluruh unit koperasi beserta jumlah staf aktif (bebas N+1 via withCount).
     *
     * @return Collection<int, Koperasi>
     */
    #[Computed]
    public function koperasis(): Collection
    {
        $search = trim($this->search);

        return Koperasi::query()
            ->withCount([
                'users as active_staff_count' => fn ($q) => $q->where('is_active', true),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * Membuka atau menutup panel pendaftaran koperasi baru.
     */
    public function toggleCreateForm(): void
    {
        $this->showCreateForm = ! $this->showCreateForm;
        $this->editingId = null;
        $this->resetValidation();
    }

    /**
     * Memvalidasi input dan mendelegasikan pembuatan unit koperasi + Admin perdana
     * ke KoperasiManagementService secara atomik.
     */
    public function createKoperasi(KoperasiManagementService $service): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'openTime' => ['required', 'string', 'max:10'],
            'closeTime' => ['required', 'string', 'max:10'],
            'bankName' => ['nullable', 'string', 'max:100'],
            'bankAccountNumber' => ['nullable', 'string', 'max:50'],
            'gatewayMerchantId' => ['nullable', 'string', 'max:120'],
            'xenditSecretKey' => ['nullable', 'string', 'max:255'],
            'xenditWebhookToken' => ['nullable', 'string', 'max:255'],
            'adminName' => ['required', 'string', 'max:120'],
            'adminEmail' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'adminPassword' => ['required', 'string', Password::min(8)],
        ], [], [
            'name' => 'nama koperasi',
            'address' => 'alamat satuan',
            'email' => 'surel resmi koperasi',
            'adminName' => 'nama admin koperasi',
            'adminEmail' => 'surel login admin',
            'adminPassword' => 'kata sandi admin',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $result = $service->createWithInitialAdmin(
            koperasiData: [
                'name' => $validated['name'],
                'address' => $validated['address'],
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'open_time' => $validated['openTime'],
                'close_time' => $validated['closeTime'],
                'bank_name' => $validated['bankName'] ?? null,
                'bank_account_number' => $validated['bankAccountNumber'] ?? null,
                'gateway_merchant_id' => $validated['gatewayMerchantId'] ?? null,
                'xendit_secret_key' => $validated['xenditSecretKey'] ?? null,
                'xendit_webhook_token' => $validated['xenditWebhookToken'] ?? null,
            ],
            adminData: [
                'name' => $validated['adminName'],
                'email' => $validated['adminEmail'],
                'password' => $validated['adminPassword'],
            ],
            actor: $actor,
        );

        $this->reset([
            'showCreateForm',
            'name',
            'address',
            'phone',
            'email',
            'bankName',
            'bankAccountNumber',
            'gatewayMerchantId',
            'xenditSecretKey',
            'xenditWebhookToken',
            'adminName',
            'adminEmail',
            'adminPassword',
        ]);
        $this->openTime = '08:00';
        $this->closeTime = '17:00';

        unset($this->koperasis);
        session()->flash('status', "Unit {$result['koperasi']->name} berhasil didaftarkan beserta akun {$result['admin']->email}.");
    }

    /**
     * Memuat profil koperasi ke form edit.
     * Kolom rahasia Xendit sengaja dikosongkan agar tidak pernah terekspos ke DOM browser.
     */
    public function startEdit(int $koperasiId): void
    {
        $koperasi = Koperasi::query()->findOrFail($koperasiId);

        $this->showCreateForm = false;
        $this->editingId = (int) $koperasi->id;
        $this->editName = (string) $koperasi->name;
        $this->editAddress = (string) $koperasi->address;
        $this->editPhone = (string) ($koperasi->phone ?? '');
        $this->editEmail = (string) ($koperasi->email ?? '');
        $this->editOpenTime = substr((string) ($koperasi->open_time ?? '08:00'), 0, 5);
        $this->editCloseTime = substr((string) ($koperasi->close_time ?? '17:00'), 0, 5);
        $this->editBankName = (string) ($koperasi->bank_name ?? '');
        $this->editBankAccountNumber = (string) ($koperasi->bank_account_number ?? '');
        $this->editGatewayMerchantId = '';
        $this->editXenditSecretKey = '';
        $this->editXenditWebhookToken = '';
        $this->resetCustomGateway = false;
        $this->resetValidation();
    }

    /**
     * Membatalkan mode edit dan membersihkan seluruh state input sensitif.
     */
    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->reset([
            'editName',
            'editAddress',
            'editPhone',
            'editEmail',
            'editBankName',
            'editBankAccountNumber',
            'editGatewayMerchantId',
            'editXenditSecretKey',
            'editXenditWebhookToken',
            'resetCustomGateway',
        ]);
        $this->resetValidation();
    }

    /**
     * Menyimpan perubahan profil dan (opsional) override kredensial Xendit koperasi.
     */
    public function saveEdit(KoperasiManagementService $service): void
    {
        if ($this->editingId === null) {
            return;
        }

        $koperasi = Koperasi::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:150'],
            'editAddress' => ['required', 'string', 'max:500'],
            'editPhone' => ['nullable', 'string', 'max:25'],
            'editEmail' => ['nullable', 'string', 'email', 'max:150'],
            'editOpenTime' => ['required', 'string', 'max:10'],
            'editCloseTime' => ['required', 'string', 'max:10'],
            'editBankName' => ['nullable', 'string', 'max:100'],
            'editBankAccountNumber' => ['nullable', 'string', 'max:50'],
            'editGatewayMerchantId' => ['nullable', 'string', 'max:120'],
            'editXenditSecretKey' => ['nullable', 'string', 'max:255'],
            'editXenditWebhookToken' => ['nullable', 'string', 'max:255'],
            'resetCustomGateway' => ['boolean'],
        ], [], [
            'editName' => 'nama koperasi',
            'editAddress' => 'alamat satuan',
            'editEmail' => 'surel resmi koperasi',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $service->updateProfileAndGateway(
            koperasi: $koperasi,
            data: [
                'name' => $validated['editName'],
                'address' => $validated['editAddress'],
                'phone' => $validated['editPhone'] ?? null,
                'email' => $validated['editEmail'] ?? null,
                'open_time' => $validated['editOpenTime'],
                'close_time' => $validated['editCloseTime'],
                'bank_name' => $validated['editBankName'] ?? null,
                'bank_account_number' => $validated['editBankAccountNumber'] ?? null,
                'gateway_merchant_id' => $validated['editGatewayMerchantId'] ?? null,
                'xendit_secret_key' => $validated['editXenditSecretKey'] ?? null,
                'xendit_webhook_token' => $validated['editXenditWebhookToken'] ?? null,
                'reset_custom_gateway' => $validated['resetCustomGateway'],
            ],
            actor: $actor,
        );

        $this->cancelEdit();
        unset($this->koperasis);
        session()->flash('status', "Profil dan konfigurasi pembayaran {$koperasi->name} berhasil diperbarui.");
    }

    /**
     * Mengubah status operasional koperasi ('active' <-> 'inactive').
     */
    public function toggleStatus(int $koperasiId, KoperasiManagementService $service): void
    {
        $koperasi = Koperasi::query()->findOrFail($koperasiId);
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $nextStatus = $koperasi->status === 'active'
            ? KoperasiManagementService::STATUS_INACTIVE
            : KoperasiManagementService::STATUS_ACTIVE;

        $updated = $service->setStatus($koperasi, $nextStatus, $actor);

        unset($this->koperasis);
        session()->flash('status', "Status {$updated->name} diubah menjadi ".strtoupper($updated->status).'.');
    }
};
?>

<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-emerald-100 px-4 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    {{-- Bilah Pencarian & Tombol Pendaftaran Unit Baru --}}
    <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="min-w-[16rem] flex-1">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nama unit koperasi, slug, surel, atau alamat satuan…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            />
        </div>

        <x-button type="button" wire:click="toggleCreateForm">
            {{ $showCreateForm ? 'Tutup Form' : '+ Tambah Unit Koperasi' }}
        </x-button>
    </section>

    {{-- Form Pendaftaran Unit Koperasi Baru & Admin Koperasi Perdana --}}
    @if ($showCreateForm)
        <section class="rounded-xl border border-slate-300 bg-white p-6 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="text-base font-bold">Registrasi Unit Koperasi &amp; Admin Koperasi Perdana</h2>
            <p class="mt-1 text-xs text-slate-500">
                Slug URL koperasi dibuat otomatis. Secara bawaan unit memakai akun Xendit Sandbox terpusat; isi bagian Override Xendit hanya jika unit memiliki akun Xendit sendiri.
            </p>

            <form wire:submit="createKoperasi" class="mt-4 space-y-5">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="name" label="Nama Resmi Koperasi" wire:model="name" placeholder="Primkopad Yonif 502" required />
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="email" label="Surel Resmi Koperasi (Opsional)" type="email" wire:model="email" placeholder="kontak@yonif502.koperasi.id" />
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="phone" label="Nomor Telepon Satuan (Opsional)" wire:model="phone" placeholder="0341-xxxxxx" />
                        @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="openTime" label="Jam Buka (WIB)" type="time" wire:model="openTime" required />
                        <x-input name="closeTime" label="Jam Tutup (WIB)" type="time" wire:model="closeTime" required />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="address" label="Alamat Lengkap Satuan" wire:model="address" placeholder="Jl. Raya Kesatrian No. 1, Malang" required />
                        @error('address') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="bankName" label="Nama Bank Settlement (Opsional)" wire:model="bankName" placeholder="BRI / Mandiri" />
                    </div>

                    <div>
                        <x-input name="bankAccountNumber" label="Nomor Rekening Settlement (Opsional)" wire:model="bankAccountNumber" />
                    </div>
                </div>

                {{-- Bagian Akun Admin Koperasi Perdana --}}
                <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Akun Admin Koperasi Perdana</h3>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <x-input name="adminName" label="Nama Admin Koperasi" wire:model="adminName" placeholder="Kapten Budi Santoso" required />
                            @error('adminName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <x-input name="adminEmail" label="Surel Login Admin" type="email" wire:model="adminEmail" placeholder="admin.yonif502@koperasi.id" required />
                            @error('adminEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <x-input name="adminPassword" label="Kata Sandi Awal (min. 8 karakter)" type="password" wire:model="adminPassword" required />
                            @error('adminPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                {{-- Bagian Override Xendit (Opsional & Terenkripsi) --}}
                <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Override Xendit Per Koperasi (Opsional — Kosongkan untuk Default Pusat)</h3>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <x-input name="gatewayMerchantId" label="Xendit Business / Merchant ID" wire:model="gatewayMerchantId" />
                        <x-input name="xenditSecretKey" label="Xendit Secret API Key" type="password" wire:model="xenditSecretKey" />
                        <x-input name="xenditWebhookToken" label="Xendit Webhook Callback Token" type="password" wire:model="xenditWebhookToken" />
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <x-button type="button" variant="secondary" wire:click="toggleCreateForm">Batal</x-button>
                    <x-button type="submit">Simpan &amp; Aktifkan Koperasi</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Form Edit Profil & Konfigurasi Xendit --}}
    @if ($editingId !== null)
        <section class="rounded-xl border border-amber-300 bg-white p-6 dark:border-amber-700 dark:bg-slate-900">
            <h2 class="text-base font-bold">Ubah Profil &amp; Konfigurasi Pembayaran Unit Koperasi</h2>
            <p class="mt-1 text-xs text-slate-500">
                Biarkan kolom kredensial Xendit kosong jika tidak ingin mengganti nilai tersimpan, atau centang opsi reset untuk kembali ke akun Xendit Sandbox terpusat.
            </p>

            <form wire:submit="saveEdit" class="mt-4 space-y-4">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="editName" label="Nama Resmi Koperasi" wire:model="editName" required />
                        @error('editName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="editEmail" label="Surel Resmi Koperasi" type="email" wire:model="editEmail" />
                        @error('editEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="editPhone" label="Nomor Telepon" wire:model="editPhone" />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="editOpenTime" label="Jam Buka (WIB)" type="time" wire:model="editOpenTime" required />
                        <x-input name="editCloseTime" label="Jam Tutup (WIB)" type="time" wire:model="editCloseTime" required />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="editAddress" label="Alamat Satuan" wire:model="editAddress" required />
                        @error('editAddress') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="editBankName" label="Nama Bank Settlement" wire:model="editBankName" />
                    </div>

                    <div>
                        <x-input name="editBankAccountNumber" label="Nomor Rekening Settlement" wire:model="editBankAccountNumber" />
                    </div>

                    <div>
                        <x-input name="editGatewayMerchantId" label="Ganti Xendit Merchant ID (Opsional)" wire:model="editGatewayMerchantId" />
                    </div>

                    <div>
                        <x-input name="editXenditSecretKey" label="Ganti Xendit Secret Key (Opsional)" type="password" wire:model="editXenditSecretKey" />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="editXenditWebhookToken" label="Ganti Xendit Webhook Token (Opsional)" type="password" wire:model="editXenditWebhookToken" />
                    </div>

                    <div class="md:col-span-2">
                        <label class="inline-flex min-h-11 items-center gap-2 text-sm text-amber-800 dark:text-amber-300">
                            <input type="checkbox" wire:model="resetCustomGateway" class="rounded border-slate-300" />
                            <span>Hapus override kredensial koperasi &amp; gunakan Xendit Sandbox terpusat (.env)</span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <x-button type="button" variant="secondary" wire:click="cancelEdit">Batal</x-button>
                    <x-button type="submit">Simpan Perubahan</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Tabel Daftar Unit Koperasi --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Daftar Unit Koperasi ({{ $this->koperasis->count() }})</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[54rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Unit Koperasi</th>
                        <th class="py-2 pe-3">Kontak &amp; Jam Buka</th>
                        <th class="py-2 pe-3">Mode Pembayaran Xendit</th>
                        <th class="py-2 pe-3 text-right">Staf Aktif</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->koperasis as $kop)
                        @php($creds = is_array($kop->gateway_credentials) ? $kop->gateway_credentials : [])
                        @php($hasCustomXendit = ! empty($creds['xendit_secret_key']))
                        <tr wire:key="kop-row-{{ $kop->id }}">
                            <td class="py-3 pe-3">
                                <p class="font-bold">{{ $kop->name }}</p>
                                <p class="font-mono text-xs text-slate-500">/k/{{ $kop->slug }}</p>
                            </td>
                            <td class="py-3 pe-3">
                                <p class="text-xs text-slate-700 dark:text-slate-300">{{ $kop->address }}</p>
                                <p class="font-mono text-xs text-slate-500">
                                    {{ substr((string) $kop->open_time, 0, 5) }}–{{ substr((string) $kop->close_time, 0, 5) }} WIB
                                    @if ($kop->email) · {{ $kop->email }} @endif
                                    @if ($kop->phone) · {{ $kop->phone }} @endif
                                </p>
                            </td>
                            <td class="py-3 pe-3 text-xs">
                                @if ($hasCustomXendit)
                                    <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                                        Override Koperasi
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                                        Default Xendit Pusat
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 pe-3 text-right font-semibold">{{ $kop->active_staff_count }}</td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$kop->status === 'active' ? 'active' : 'inactive'">
                                    {{ strtoupper($kop->status) }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 text-right">
                                <div class="inline-flex flex-wrap justify-end gap-2">
                                    <button
                                        type="button"
                                        wire:click="startEdit({{ $kop->id }})"
                                        class="min-h-11 rounded-lg border border-slate-300 px-3 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                    >
                                        Ubah
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $kop->id }})"
                                        class="min-h-11 rounded-lg border border-slate-300 px-3 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                    >
                                        {{ $kop->status === 'active' ? 'Tangguhkan' : 'Aktifkan' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6">
                                <x-empty-state
                                    title="Belum ada unit koperasi terdaftar"
                                    description="Klik tombol Tambah Unit Koperasi untuk mendaftarkan satuan pertama."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>