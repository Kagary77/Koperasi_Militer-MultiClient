<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: MANAJEMEN KARYAWAN KOPERASI (`ordering::employee-manager`)
 * ============================================================================
 * Fungsi:
 *   Antarmuka minimalis khusus Admin Koperasi untuk mengelola staf unit:
 *   1. Panel formulir collapsible (`showForm`) untuk tambah/ubah Kasir & Admin.
 *   2. Tabel staf dengan pencarian cepat, status aktif, dan aksi nonaktifkan
 *      (otomatis memutus sesi aktif staf nonaktif lewat `SetKoperasiContext`).
 *
 * Korelasi:
 *   - Layanan domain : `App\Modules\Ordering\Services\EmployeeService`.
 *   - Keamanan       : Otorisasi ulang Admin Koperasi aktif & `KoperasiContext`.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Models\User;
use App\Modules\Ordering\Services\EmployeeService;
use App\Support\Tenancy\KoperasiContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $koperasiId = 0;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'kasir';

    public string $password = '';

    public string $search = '';

    public function mount(int $koperasiId): void
    {
        $this->koperasiId = $koperasiId;
    }

    /**
     * Penjaga otorisasi khusus Admin Koperasi & pemulihan `KoperasiContext`.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless(
            $user instanceof User
            && $user->isAdminKoperasi()
            && (int) $user->koperasi_id === $this->koperasiId,
            403,
        );

        app(KoperasiContext::class)->set(Koperasi::query()->findOrFail($this->koperasiId));
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function employees(): Collection
    {
        return User::query()
            ->where('koperasi_id', $this->koperasiId)
            ->whereIn('role', EmployeeService::ALLOWED_ROLES)
            ->when($this->search !== '', function ($query): void {
                $like = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();
    }

    public function toggleForm(): void
    {
        if ($this->showForm) {
            $this->resetForm();
            $this->showForm = false;
        } else {
            $this->resetForm();
            $this->showForm = true;
        }
    }

    public function save(): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            'role' => ['required', Rule::in(EmployeeService::ALLOWED_ROLES)],
            'password' => $this->editingId === null
                ? ['required', 'string', 'min:8', 'max:100']
                : ['nullable', 'string', 'min:8', 'max:100'],
        ];

        $data = $this->validate($rules, [
            'email.unique' => 'Email karyawan sudah terdaftar.',
        ], [
            'name' => 'nama',
            'email' => 'email',
            'role' => 'peran',
            'password' => 'kata sandi',
        ]);

        $koperasi = app(KoperasiContext::class)->koperasi();
        $service = app(EmployeeService::class);
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        try {
            if ($this->editingId === null) {
                $service->create($koperasi, $data, $actor);
                session()->flash('status', 'Akun karyawan ditambahkan.');
            } else {
                $employee = User::query()
                    ->where('koperasi_id', $this->koperasiId)
                    ->whereIn('role', EmployeeService::ALLOWED_ROLES)
                    ->findOrFail($this->editingId);

                $service->update($koperasi, $employee, $data, $actor);
                session()->flash('status', 'Data karyawan diperbarui.');
            }
        } catch (DomainException $e) {
            $this->addError('employee', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->resetForm();
    }

    public function edit(int $employeeId): void
    {
        $employee = User::query()
            ->where('koperasi_id', $this->koperasiId)
            ->whereIn('role', EmployeeService::ALLOWED_ROLES)
            ->findOrFail($employeeId);

        $this->showForm = true;
        $this->editingId = $employee->id;
        $this->name = $employee->name;
        $this->email = $employee->email;
        $this->role = $employee->role;
        $this->password = '';
        $this->resetValidation();
    }

    public function toggleActive(int $employeeId): void
    {
        $employee = User::query()
            ->where('koperasi_id', $this->koperasiId)
            ->whereIn('role', EmployeeService::ALLOWED_ROLES)
            ->findOrFail($employeeId);

        $koperasi = app(KoperasiContext::class)->koperasi();
        /** @var User $actor */
        $actor = Auth::guard('web')->user();

        try {
            $updated = app(EmployeeService::class)->setActive($koperasi, $employee, ! $employee->is_active, $actor);
            session()->flash(
                'status',
                $updated->is_active ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan dan sesi diakhiri.',
            );
        } catch (DomainException $e) {
            $this->addError('employee', $e->getMessage());
        }

        unset($this->employees);
    }

    public function cancelEdit(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'email', 'password']);
        $this->role = 'kasir';
        $this->resetValidation();
        unset($this->employees);
    }
};
?>

<div class="space-y-5">
    @if (session('status'))
        <div class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @error('employee')
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
            {{ $message }}
        </div>
    @enderror

    {{-- Bar Pencarian & Tombol Tambah Karyawan --}}
    <section class="flex flex-wrap items-center justify-between gap-3">
        <div class="relative min-w-[14rem] flex-1 sm:max-w-xs">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nama atau surel…"
                class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm shadow-2xs focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
            />
        </div>

        <x-button type="button" :variant="$showForm ? 'secondary' : 'primary'" wire:click="toggleForm">
            {{ $showForm ? 'Tutup Form' : '+ Karyawan' }}
        </x-button>
    </section>

    {{-- Form Tambah / Ubah Karyawan (Collapsible) --}}
    @if ($showForm || $editingId !== null)
        <section class="rounded-2xl border border-brand-200 bg-white p-6 shadow-xs dark:border-brand-800/60 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $editingId ? 'Ubah Karyawan' : 'Karyawan Baru' }}</h2>
                <button type="button" wire:click="cancelEdit" class="text-xs font-semibold text-slate-400 hover:text-slate-700">Tutup ✕</button>
            </div>

            <form wire:submit="save" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <x-input name="name" label="Nama Lengkap" wire:model="name" required />
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <x-input name="email" label="Surel" type="email" wire:model="email" required />
                    @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="role" class="text-xs font-semibold text-slate-600 dark:text-slate-300">Peran</label>
                    <select
                        id="role"
                        wire:model="role"
                        class="min-h-11 rounded-xl border border-slate-200 bg-white px-3.5 text-sm dark:border-slate-700 dark:bg-slate-900"
                    >
                        <option value="kasir">Kasir</option>
                        <option value="admin_koperasi">Admin Koperasi</option>
                    </select>
                    @error('role') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <x-input
                        name="password"
                        :label="$editingId ? 'Sandi Baru (opsional)' : 'Kata Sandi (min. 8)'"
                        type="password"
                        wire:model="password"
                    />
                    @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end gap-2 sm:col-span-2">
                    <x-button type="button" variant="secondary" wire:click="cancelEdit">Batal</x-button>
                    <x-button type="submit">{{ $editingId ? 'Simpan Perubahan' : 'Simpan Karyawan' }}</x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Tabel Daftar Karyawan --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Karyawan</h2>
            <span class="text-xs text-slate-400 tabular-nums">{{ $this->employees->count() }} akun</span>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[40rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">Nama</th>
                        <th class="pb-2.5 pe-3 font-semibold">Surel</th>
                        <th class="pb-2.5 pe-3 font-semibold">Peran</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        <th class="pb-2.5 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($this->employees as $employee)
                        <tr wire:key="emp-{{ $employee->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3.5 pe-3 text-sm font-bold text-slate-900 dark:text-white">{{ $employee->name }}</td>
                            <td class="py-3.5 pe-3 font-mono text-slate-500">{{ $employee->email }}</td>
                            <td class="py-3.5 pe-3 font-medium text-slate-700 dark:text-slate-300">
                                {{ $employee->role === 'admin_koperasi' ? 'Admin Koperasi' : 'Kasir' }}
                            </td>
                            <td class="py-3.5 pe-3">
                                <x-status-badge :status="$employee->is_active ? 'active' : 'inactive'">
                                    {{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="edit({{ $employee->id }})"
                                        class="min-h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    >
                                        Ubah
                                    </button>
                                    @if ((int) $employee->id !== (int) auth('web')->id())
                                        <button
                                            type="button"
                                            wire:click="toggleActive({{ $employee->id }})"
                                            @if ($employee->is_active)
                                                wire:confirm="Nonaktifkan {{ $employee->name }}?"
                                            @endif
                                            class="min-h-9 rounded-lg border px-3 text-xs font-semibold {{ $employee->is_active ? 'border-red-200 bg-red-50/70 text-red-700 hover:bg-red-100 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-400' : 'border-emerald-200 bg-emerald-50/70 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-400' }}"
                                        >
                                            {{ $employee->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6">
                                <x-empty-state title="Belum ada karyawan" description="Klik + Karyawan untuk menambahkan kasir atau admin." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>