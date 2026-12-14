<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: JEJAK AUDIT LINTAS TENANT (`pusat::audit-log-viewer`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan riwayat audit bersifat read-only dari seluruh aktivitas penting
 *   (aksi pengguna, proses otomatis scheduler, dan webhook Xendit) lintas koperasi
 *   dengan filter pencarian, unit koperasi, jenis aktor, dan paginasi.
 *
 * Korelasi:
 *   - Tabel & Model  : App\Models\AuditLog (`audit_logs`), App\Models\Koperasi (`koperasis`).
 *   - Sumber data    : Seluruh penulisan berasal dari App\Services\Shared\AuditLogger
 *                      yang dipanggil oleh modul Pusat, Catalog, Pos, Payments, Ordering, Reporting.
 *   - Zona waktu     : Waktu tampilan dikonversi otomatis ke WIB (`config('app.display_timezone')`).
 * ============================================================================
 */

use App\Models\AuditLog;
use App\Models\Koperasi;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $selectedKoperasiId = '';

    public string $selectedActorType = '';

    /**
     * Penjaga otorisasi sisi server: khusus Super Admin aktif.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    // Reset halaman paginasi setiap kali filter berubah agar tidak terjebak di halaman kosong
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSelectedKoperasiId(): void
    {
        $this->resetPage();
    }

    public function updatedSelectedActorType(): void
    {
        $this->resetPage();
    }

    /**
     * Daftar unit koperasi untuk dropdown filter dan pemetaan nama tenant (bebas N+1).
     *
     * @return Collection<int, Koperasi>
     */
    #[Computed]
    public function koperasis(): Collection
    {
        return Koperasi::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Peta [koperasi_id => nama] agar tabel menampilkan nama koperasi tanpa query tambahan per baris.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function koperasiNames(): array
    {
        return $this->koperasis->pluck('name', 'id')->all();
    }

    /**
     * Daftar jejak audit terbaru dengan paginasi 20 baris per halaman.
     *
     * @return LengthAwarePaginator<int, AuditLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return AuditLog::query()
            ->when($this->selectedKoperasiId === 'pusat', fn ($q) => $q->whereNull('koperasi_id'))
            ->when(
                $this->selectedKoperasiId !== '' && $this->selectedKoperasiId !== 'pusat',
                fn ($q) => $q->where('koperasi_id', (int) $this->selectedKoperasiId),
            )
            ->when(
                in_array($this->selectedActorType, ['user', 'system', 'webhook'], true),
                fn ($q) => $q->where('actor_type', $this->selectedActorType),
            )
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q->where('action', 'like', $like)
                    ->orWhere('model_type', 'like', $like));
            })
            ->latest('id')
            ->paginate(20);
    }
};
?>

<div class="space-y-6">
    {{-- Panel Filter Jejak Audit --}}
    <section class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-3 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari nama aksi atau model (mis. koperasi_created)…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            />
        </div>

        <div>
            <select
                wire:model.live="selectedKoperasiId"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            >
                <option value="">Semua Unit Koperasi &amp; Pusat</option>
                <option value="pusat">Hanya Tingkat Pusat</option>
                @foreach ($this->koperasis as $kop)
                    <option value="{{ $kop->id }}">{{ $kop->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <select
                wire:model.live="selectedActorType"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            >
                <option value="">Semua Sumber Aktor</option>
                <option value="user">Pengguna (User)</option>
                <option value="system">Otomatisasi Sistem (Scheduler)</option>
                <option value="webhook">Webhook Pembayaran (Xendit)</option>
            </select>
        </div>
    </section>

    {{-- Tabel Jejak Audit Read-Only --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Jejak Audit Lintas Tenant (Read-Only)</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[52rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Waktu (WIB)</th>
                        <th class="py-2 pe-3">Aktor</th>
                        <th class="py-2 pe-3">Aksi</th>
                        <th class="py-2 pe-3">Target</th>
                        <th class="py-2 pe-3">Lingkup</th>
                        <th class="py-2">Ringkasan Data Baru</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->logs as $log)
                        <tr wire:key="audit-row-{{ $log->id }}">
                            <td class="py-3 pe-3 font-mono text-xs text-slate-500">
                                {{ optional($log->created_at)?->setTimezone(config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$log->actor_type === 'webhook' ? 'pending' : ($log->actor_type === 'system' ? 'default' : 'active')">
                                    {{ strtoupper((string) $log->actor_type) }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 pe-3 font-mono text-xs font-semibold">{{ $log->action }}</td>
                            <td class="py-3 pe-3 font-mono text-xs text-slate-600 dark:text-slate-300">
                                {{ class_basename((string) $log->model_type) }}@if ($log->model_id) #{{ $log->model_id }}@endif
                            </td>
                            <td class="py-3 pe-3 text-xs font-medium">
                                {{ $log->koperasi_id !== null ? ($this->koperasiNames[$log->koperasi_id] ?? 'Unit #'.$log->koperasi_id) : 'PUSAT' }}
                            </td>
                            <td class="py-3 font-mono text-xs text-slate-500">
                                {{ is_array($log->new_values) ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : (string) $log->new_values }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6">
                                <x-empty-state title="Tidak ada catatan audit" description="Belum ada aktivitas yang cocok dengan filter saat ini." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $this->logs->links() }}
        </div>
    </section>
</div>