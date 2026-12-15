<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN UNIT KOPERASI (`pusat::koperasi-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka Super Admin Pusat untuk mendaftarkan unit koperasi baru beserta
 *   akun Admin Koperasi perdana, memperbarui profil/jam operasional/rekening/email,
 *   mengatur override kredensial Xendit per unit (opsional), serta mengubah status
 *   operasional (`active` <-> `inactive`).
 *
 * Korelasi:
 *   - Service domain : `App\Modules\Pusat\Services\KoperasiManagementService`
 *   - Model & Tabel  : `App\Models\Koperasi` (`koperasis`), `App\Models\User` (`users`)
 *   - Pembayaran     : Jika kolom override Xendit dikosongkan, unit otomatis memakai
 *                      akun Xendit Sandbox terpusat dari `.env` (`config/services.php`).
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
     * ke `KoperasiManagementService` secara atomik.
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
     * Mengubah status operasional koperasi (`active` <-> `inactive`).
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
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    {{-- Header Ringkas + Pencarian + Tombol Tambah --}}
    <section class="flex flex-wrap items-center justify-between gap-3">
        <div class="relative min-w-[16rem] flex-1 sm:max-w-md">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari unit, slug, atau alamat…"
                class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm text-slate-900 placeholder-slate-400 shadow-2xs transition focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-900/10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
            />
        </div>

        <x-button type="button" :variant="$showCreateForm ? 'secondary' : 'primary'" wire:click="toggleCreateForm">
            {{ $showCreateForm ? 'Tutup Form' : '+ Unit Baru' }}
        </x-button>
    </section>

    {{-- Form Registrasi Unit Koperasi & Admin Perdana --}}
    @if ($showCreateForm)
        <section class="rounded-2xl border border-brand-200 bg-white p-6 shadow-xs dark:border-brand-800/60 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Registrasi Unit &amp; Admin Perdana</h2>
                <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-semibold text-brand-800 dark:bg-brand-900/40 dark:text-brand-300">Default Xendit Pusat</span>
            </div>

            <form wire:submit="createKoperasi" class="mt-5 space-y-5">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="name" label="Nama Koperasi" wire:model="name" placeholder="Primkopad Yonif 502" required />
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="email" label="Surel Resmi (Opsional)" type="email" wire:model="email" placeholder="kontak@yonif502.koperasi.id" />
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="phone" label="Telepon (Opsional)" wire:model="phone" placeholder="0341-xxxxxx" />
                        @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="openTime" label="Jam Buka (WIB)" type="time" wire:model="openTime" required />
                        <x-input name="closeTime" label="Jam Tutup (WIB)" type="time" wire:model="closeTime" required />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="address" label="Alamat Satuan" wire:model="address" placeholder="Jl. Raya Kesatrian No. 1, Malang" required />
                        @error('address') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <x-input name="bankName" label="Bank Settlement (Opsional)" wire:model="bankName" placeholder="BRI / Mandiri" />
                    <x-input name="bankAccountNumber" label="No. Rekening (Opsional)" wire:model="bankAccountNumber" />
                </div>

                {{-- Admin Koperasi Perdana --}}
                <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Admin Koperasi Perdana</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <x-input name="adminName" label="Nama Admin" wire:model="adminName" placeholder="Kapten Budi Santoso" required />
                            @error('adminName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <x-input name="adminEmail" label="Surel Login" type="email" wire:model="adminEmail" placeholder="admin.yonif502@koperasi.id" required />
                            @error('adminEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <x-input name="adminPassword" label="Kata Sandi (min. 8)" type="password" wire:model="adminPassword" required />
                            @error('adminPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                {{-- Override Xendit (Opsional) --}}
                <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Override Xendit Unit (Opsional)</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <x-input name="gatewayMerchantId" label="Merchant ID" wire:model="gatewayMerchantId" />
                        <x-input name="xenditSecretKey" label="Secret API Key" type="password" wire:model="xenditSecretKey" />
                        <x-input name="xenditWebhookToken" label="Webhook Token" type="password" wire:model="xenditWebhookToken" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <x-button type="button" variant="secondary" wire:click="toggleCreateForm">Batal</x-button>
                    <x-button type="submit">Simpan &amp; Aktifkan</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Form Ubah Profil & Gateway Unit --}}
    @if ($editingId !== null)
        <section class="rounded-2xl border border-amber-300/80 bg-white p-6 shadow-xs dark:border-amber-700/60 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Ubah Profil &amp; Gateway Unit</h2>
                <button type="button" wire:click="cancelEdit" class="text-xs font-semibold text-slate-400 hover:text-slate-700">Tutup ✕</button>
            </div>

            <form wire:submit="saveEdit" class="mt-5 space-y-4">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="editName" label="Nama Koperasi" wire:model="editName" required />
                        @error('editName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="editEmail" label="Surel Resmi" type="email" wire:model="editEmail" />
                        @error('editEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <x-input name="editPhone" label="Telepon" wire:model="editPhone" />

                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="editOpenTime" label="Jam Buka (WIB)" type="time" wire:model="editOpenTime" required />
                        <x-input name="editCloseTime" label="Jam Tutup (WIB)" type="time" wire:model="editCloseTime" required />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="editAddress" label="Alamat Satuan" wire:model="editAddress" required />
                        @error('editAddress') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <x-input name="editBankName" label="Bank Settlement" wire:model="editBankName" />
                    <x-input name="editBankAccountNumber" label="No. Rekening" wire:model="editBankAccountNumber" />
                </div>

                <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Override Xendit (Kosongkan jika tetap)</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <x-input name="editGatewayMerchantId" label="Merchant ID" wire:model="editGatewayMerchantId" />
                        <x-input name="editXenditSecretKey" label="Secret Key" type="password" wire:model="editXenditSecretKey" />
                        <x-input name="editXenditWebhookToken" label="Webhook Token" type="password" wire:model="editXenditWebhookToken" />
                    </div>

                    <label class="mt-3 inline-flex min-h-10 items-center gap-2 text-xs font-medium text-amber-800 dark:text-amber-300">
                        <input type="checkbox" wire:model="resetCustomGateway" class="rounded border-slate-300 text-brand-900" />
                        <span>Reset override &amp; gunakan Xendit Pusat (.env)</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <x-button type="button" variant="secondary" wire:click="cancelEdit">Batal</x-button>
                    <x-button type="submit">Simpan Perubahan</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Tabel Daftar Unit Koperasi --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Unit Koperasi</h2>
            <span class="text-xs text-slate-400 tabular-nums">{{ $this->koperasis->count() }} unit</span>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[54rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">Unit</th>
                        <th class="pb-2.5 pe-3 font-semibold">Kontak &amp; Operasional</th>
                        <th class="pb-2.5 pe-3 font-semibold">Gateway</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Staf</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        <th class="pb-2.5 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($this->koperasis as $kop)
                        @php($creds = is_array($kop->gateway_credentials) ? $kop->gateway_credentials : [])
                        @php($hasCustomXendit = ! empty($creds['xendit_secret_key']))
                        <tr wire:key="kop-row-{{ $kop->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3.5 pe-3">
                                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $kop->name }}</p>
                                <p class="font-mono text-[11px] text-slate-400">/k/{{ $kop->slug }}</p>
                            </td>
                            <td class="py-3.5 pe-3">
                                <p class="text-slate-700 dark:text-slate-300">{{ $kop->address }}</p>
                                <p class="mt-0.5 font-mono text-[11px] text-slate-400">
                                    {{ substr((string) $kop->open_time, 0, 5) }}–{{ substr((string) $kop->close_time, 0, 5) }} WIB
                                    @if ($kop->email) · {{ $kop->email }} @endif
                                    @if ($kop->phone) · {{ $kop->phone }} @endif
                                </p>
                            </td>
                            <td class="py-3.5 pe-3">
                                @if ($hasCustomXendit)
                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-950/40 dark:text-amber-300">
                                        Override Unit
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-brand-50 px-2.5 py-0.5 text-[11px] font-semibold text-brand-800 ring-1 ring-inset ring-brand-700/15 dark:bg-brand-900/40 dark:text-brand-300">
                                        Xendit Pusat
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 pe-3 text-right font-bold text-slate-800 tabular-nums dark:text-slate-200">
                                {{ $kop->active_staff_count }}
                            </td>
                            <td class="py-3.5 pe-3">
                                <x-status-badge :status="$kop->status === 'active' ? 'active' : 'inactive'">
                                    {{ $kop->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="startEdit({{ $kop->id }})"
                                        class="min-h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    >
                                        Ubah
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $kop->id }})"
                                        class="min-h-9 rounded-lg border px-3 text-xs font-semibold transition {{ $kop->status === 'active' ? 'border-red-200 bg-red-50/70 text-red-700 hover:bg-red-100 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-400' : 'border-emerald-200 bg-emerald-50/70 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-400' }}"
                                    >
                                        {{ $kop->status === 'active' ? 'Tangguhkan' : 'Aktifkan' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6">
                                <x-empty-state title="Belum ada unit koperasi" description="Klik + Unit Baru untuk mendaftarkan satuan pertama." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>