<?php

use App\Models\Koperasi;
use App\Models\User;
use App\Modules\Koperasi\Services\KoperasiManagementService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $search = '';

    // Form Onboarding Koperasi Baru
    public bool $showCreateForm = false;

    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $openTime = '08:00';

    public string $closeTime = '17:00';

    public string $bankName = '';

    public string $bankAccountNumber = '';

    public string $gatewayMerchantId = '';

    public string $apiKey = '';

    public string $webhookSecret = '';

    public string $adminName = '';

    public string $adminEmail = '';

    public string $adminPassword = '';

    // Form Edit Profil & Gateway QRIS Koperasi Terpilih
    public ?int $editingId = null;

    public string $editName = '';

    public string $editAddress = '';

    public string $editPhone = '';

    public string $editOpenTime = '08:00';

    public string $editCloseTime = '17:00';

    public string $editBankName = '';

    public string $editBankAccountNumber = '';

    public string $editGatewayMerchantId = '';

    public string $editApiKey = '';

    public string $editWebhookSecret = '';

    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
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
                    ->orWhere('address', 'like', $like));
            })
            ->orderBy('name')
            ->get();
    }

    public function toggleCreateForm(): void
    {
        $this->showCreateForm = ! $this->showCreateForm;
        $this->editingId = null;
        $this->resetValidation();
    }

    public function createKoperasi(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'openTime' => ['required', 'string', 'max:10'],
            'closeTime' => ['required', 'string', 'max:10'],
            'bankName' => ['nullable', 'string', 'max:80'],
            'bankAccountNumber' => ['nullable', 'string', 'max:60'],
            'gatewayMerchantId' => ['nullable', 'string', 'max:120'],
            'apiKey' => ['nullable', 'string', 'max:255'],
            'webhookSecret' => ['nullable', 'string', 'max:255'],
            'adminName' => ['required', 'string', 'max:120'],
            'adminEmail' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'adminPassword' => ['required', 'string', Password::min(8)],
        ], [], [
            'name' => 'nama koperasi',
            'address' => 'alamat satuan',
            'adminName' => 'nama admin koperasi',
            'adminEmail' => 'surel admin koperasi',
            'adminPassword' => 'kata sandi admin',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $result = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: [
                'name' => $validated['name'],
                'address' => $validated['address'],
                'phone' => $validated['phone'] ?? null,
                'open_time' => $validated['openTime'],
                'close_time' => $validated['closeTime'],
                'bank_name' => $validated['bankName'] ?? null,
                'bank_account_number' => $validated['bankAccountNumber'] ?? null,
                'gateway_merchant_id' => $validated['gatewayMerchantId'] ?? null,
                'api_key' => $validated['apiKey'] ?? null,
                'webhook_secret' => $validated['webhookSecret'] ?? null,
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
            'bankName',
            'bankAccountNumber',
            'gatewayMerchantId',
            'apiKey',
            'webhookSecret',
            'adminName',
            'adminEmail',
            'adminPassword',
        ]);
        $this->openTime = '08:00';
        $this->closeTime = '17:00';

        unset($this->koperasis);
        session()->flash('status', "Unit {$result['koperasi']->name} berhasil didaftarkan beserta akun {$result['admin']->email}.");
    }

    public function startEdit(int $koperasiId): void
    {
        $koperasi = Koperasi::query()->findOrFail($koperasiId);

        $this->showCreateForm = false;
        $this->editingId = (int) $koperasi->id;
        $this->editName = (string) $koperasi->name;
        $this->editAddress = (string) $koperasi->address;
        $this->editPhone = (string) ($koperasi->phone ?? '');
        $this->editOpenTime = substr((string) ($koperasi->open_time ?? '08:00'), 0, 5);
        $this->editCloseTime = substr((string) ($koperasi->close_time ?? '17:00'), 0, 5);
        $this->editBankName = (string) ($koperasi->bank_name ?? '');
        $this->editBankAccountNumber = (string) ($koperasi->bank_account_number ?? '');
        $this->editGatewayMerchantId = '';
        $this->editApiKey = '';
        $this->editWebhookSecret = '';
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->reset([
            'editName',
            'editAddress',
            'editPhone',
            'editBankName',
            'editBankAccountNumber',
            'editGatewayMerchantId',
            'editApiKey',
            'editWebhookSecret',
        ]);
        $this->resetValidation();
    }

    public function saveEdit(): void
    {
        if ($this->editingId === null) {
            return;
        }

        $koperasi = Koperasi::query()->findOrFail($this->editingId);

        $validated = $this->validate([
            'editName' => ['required', 'string', 'max:150'],
            'editAddress' => ['required', 'string', 'max:500'],
            'editPhone' => ['nullable', 'string', 'max:30'],
            'editOpenTime' => ['required', 'string', 'max:10'],
            'editCloseTime' => ['required', 'string', 'max:10'],
            'editBankName' => ['nullable', 'string', 'max:80'],
            'editBankAccountNumber' => ['nullable', 'string', 'max:60'],
            'editGatewayMerchantId' => ['nullable', 'string', 'max:120'],
            'editApiKey' => ['nullable', 'string', 'max:255'],
            'editWebhookSecret' => ['nullable', 'string', 'max:255'],
        ], [], [
            'editName' => 'nama koperasi',
            'editAddress' => 'alamat satuan',
        ]);

        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        app(KoperasiManagementService::class)->updateProfileAndGateway(
            koperasi: $koperasi,
            data: [
                'name' => $validated['editName'],
                'address' => $validated['editAddress'],
                'phone' => $validated['editPhone'] ?? null,
                'open_time' => $validated['editOpenTime'],
                'close_time' => $validated['editCloseTime'],
                'bank_name' => $validated['editBankName'] ?? null,
                'bank_account_number' => $validated['editBankAccountNumber'] ?? null,
                'gateway_merchant_id' => $validated['editGatewayMerchantId'] ?? null,
                'api_key' => $validated['editApiKey'] ?? null,
                'webhook_secret' => $validated['editWebhookSecret'] ?? null,
            ],
            actor: $actor,
        );

        $this->cancelEdit();
        unset($this->koperasis);
        session()->flash('status', "Profil dan konfigurasi QRIS {$koperasi->name} berhasil diperbarui.");
    }

    public function toggleStatus(int $koperasiId): void
    {
        $koperasi = Koperasi::query()->findOrFail($koperasiId);
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        $nextStatus = $koperasi->status === 'active' ? 'inactive' : 'active';
        $updated = app(KoperasiManagementService::class)->setStatus($koperasi, $nextStatus, $actor);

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

    {{-- Bar Pencarian & Tombol Tambah Unit --}}
    <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="min-w-[16rem] flex-1">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nama unit koperasi, slug, atau alamat satuan…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            />
        </div>

        <x-button type="button" wire:click="toggleCreateForm">
            {{ $showCreateForm ? 'Tutup Form' : '+ Tambah Unit Koperasi' }}
        </x-button>
    </section>

    {{-- Form Onboarding Unit Koperasi & Admin Perdana --}}
    @if ($showCreateForm)
        <section class="rounded-xl border border-slate-300 bg-white p-6 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="text-base font-bold">Registrasi Unit Koperasi &amp; Admin Koperasi Perdana</h2>
            <p class="mt-1 text-xs text-slate-500">Slug URL koperasi dibuat otomatis. Kredensial QRIS disimpan terenkripsi.</p>

            <form wire:submit="createKoperasi" class="mt-4 space-y-5">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="name" label="Nama Resmi Koperasi" wire:model="name" placeholder="Primkopad Yonif 502" required />
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="phone" label="Nomor Telepon Satuan" wire:model="phone" placeholder="0341-xxxxxx" />
                        @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="address" label="Alamat Lengkap Satuan" wire:model="address" placeholder="Jl. Raya Kesatrian No. 1, Malang" required />
                        @error('address') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="openTime" label="Jam Buka (WIB)" type="time" wire:model="openTime" required />
                    </div>

                    <div>
                        <x-input name="closeTime" label="Jam Tutup (WIB)" type="time" wire:model="closeTime" required />
                    </div>

                    <div>
                        <x-input name="bankName" label="Nama Bank Settlement" wire:model="bankName" placeholder="BRI / Mandiri" />
                    </div>

                    <div>
                        <x-input name="bankAccountNumber" label="Nomor Rekening Settlement" wire:model="bankAccountNumber" />
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Akun Admin Koperasi Perdana</h3>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <x-input name="adminName" label="Nama Admin Koperasi" wire:model="adminName" placeholder="Kapten Budi Santoso" required />
                            @error('adminName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <x-input name="adminEmail" label="Surel Login Admin" type="email" wire:model="adminEmail" placeholder="admin.yonif502@koperasi.test" required />
                            @error('adminEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <x-input name="adminPassword" label="Kata Sandi Awal (min. 8 karakter)" type="password" wire:model="adminPassword" required />
                            @error('adminPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Konfigurasi Gateway QRIS (Opsional — Terenkripsi)</h3>
                    <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <x-input name="gatewayMerchantId" label="Gateway Merchant ID (NMID)" type="password" wire:model="gatewayMerchantId" />
                        </div>
                        <div>
                            <x-input name="apiKey" label="Gateway API Key" type="password" wire:model="apiKey" />
                        </div>
                        <div>
                            <x-input name="webhookSecret" label="Gateway Webhook Secret" type="password" wire:model="webhookSecret" />
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <x-button type="button" variant="secondary" wire:click="toggleCreateForm">Batal</x-button>
                    <x-button type="submit">Simpan &amp; Aktifkan Koperasi</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Form Edit Profil & Kredensial QRIS --}}
    @if ($editingId !== null)
        <section class="rounded-xl border border-amber-300 bg-white p-6 dark:border-amber-700 dark:bg-slate-900">
            <h2 class="text-base font-bold">Ubah Profil &amp; Konfigurasi QRIS Unit Koperasi</h2>
            <p class="mt-1 text-xs text-slate-500">Kosongkan kolom kredensial QRIS jika tidak ingin mengganti nilai terenkripsi yang sudah tersimpan.</p>

            <form wire:submit="saveEdit" class="mt-4 space-y-4">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="editName" label="Nama Resmi Koperasi" wire:model="editName" required />
                        @error('editName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="editPhone" label="Nomor Telepon" wire:model="editPhone" />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="editAddress" label="Alamat Satuan" wire:model="editAddress" required />
                        @error('editAddress') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <x-input name="editOpenTime" label="Jam Buka (WIB)" type="time" wire:model="editOpenTime" required />
                    </div>

                    <div>
                        <x-input name="editCloseTime" label="Jam Tutup (WIB)" type="time" wire:model="editCloseTime" required />
                    </div>

                    <div>
                        <x-input name="editBankName" label="Nama Bank Settlement" wire:model="editBankName" />
                    </div>

                    <div>
                        <x-input name="editBankAccountNumber" label="Nomor Rekening Settlement" wire:model="editBankAccountNumber" />
                    </div>

                    <div>
                        <x-input name="editGatewayMerchantId" label="Ganti Merchant ID (Opsional)" type="password" wire:model="editGatewayMerchantId" />
                    </div>

                    <div>
                        <x-input name="editApiKey" label="Ganti API Key (Opsional)" type="password" wire:model="editApiKey" />
                    </div>

                    <div class="md:col-span-2">
                        <x-input name="editWebhookSecret" label="Ganti Webhook Secret (Opsional)" type="password" wire:model="editWebhookSecret" />
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <x-button type="button" variant="secondary" wire:click="cancelEdit">Batal</x-button>
                    <x-button type="submit">Simpan Perubahan</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Daftar Unit Koperasi --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Daftar Unit Koperasi ({{ $this->koperasis->count() }})</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[52rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Unit Koperasi</th>
                        <th class="py-2 pe-3">Alamat &amp; Jam Buka</th>
                        <th class="py-2 pe-3">Gateway QRIS</th>
                        <th class="py-2 pe-3 text-right">Staf Aktif</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->koperasis as $kop)
                        @php($creds = is_array($kop->gateway_credentials) ? $kop->gateway_credentials : [])
                        <tr wire:key="kop-row-{{ $kop->id }}">
                            <td class="py-3 pe-3">
                                <p class="font-bold">{{ $kop->name }}</p>
                                <p class="font-mono text-xs text-slate-500">/k/{{ $kop->slug }}</p>
                            </td>
                            <td class="py-3 pe-3">
                                <p class="text-xs text-slate-700 dark:text-slate-300">{{ $kop->address }}</p>
                                <p class="font-mono text-xs text-slate-500">
                                    {{ substr((string) $kop->open_time, 0, 5) }}–{{ substr((string) $kop->close_time, 0, 5) }} WIB
                                    @if ($kop->phone) · {{ $kop->phone }} @endif
                                </p>
                            </td>
                            <td class="py-3 pe-3 text-xs">
                                @if ($kop->gateway_merchant_id || isset($creds['api_key']))
                                    <p class="font-semibold text-emerald-700 dark:text-emerald-400">
                                        Merchant ID: {{ $kop->gateway_merchant_id ? 'Terkonfigurasi' : 'Belum' }}
                                    </p>
                                    <p class="text-slate-500">
                                        API Key: {{ isset($creds['api_key']) ? 'Terkonfigurasi' : 'Belum' }}
                                    </p>
                                @else
                                    <span class="text-slate-400">Belum dikonfigurasi</span>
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
                                    title="Unit koperasi tidak ditemukan"
                                    description="Klik tombol Tambah Unit Koperasi untuk mendaftarkan satuan baru."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>