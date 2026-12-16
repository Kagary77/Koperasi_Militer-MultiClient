<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: JEJAK AUDIT LINTAS TENANT (`pusat::audit-log-viewer`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan riwayat audit bersifat read-only dari seluruh aktivitas penting
 *   (aksi pengguna, proses scheduler, dan webhook Xendit) lintas koperasi
 *   dengan filter pencarian, unit koperasi, jenis aktor, dan paginasi.
 *
 * Korelasi:
 *   - Tabel & Model : `App\Models\AuditLog` (`audit_logs`), `App\Models\Koperasi`.
 *   - Sumber data   : `App\Services\Shared\AuditLogger` lintas seluruh modul.
 *   - Zona waktu    : Konversi otomatis ke WIB (`config('app.display_timezone')`).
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

<div class="space-y-5">
    {{-- Bilah Filter Ringkas --}}
    <section class="grid grid-cols-1 gap-3 md:grid-cols-3">
        <div class="relative">
            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari aksi atau model…"
                class="min-h-11 w-full rounded-xl border border-slate-200 bg-white pl-10 pr-3.5 text-sm shadow-2xs transition focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-900/10 dark:border-slate-700 dark:bg-slate-900"
            />
        </div>

        <select
            wire:model.live="selectedKoperasiId"
            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-2xs transition focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
        >
            <option value="">Semua Lingkup</option>
            <option value="pusat">Pusat</option>
            @foreach ($this->koperasis as $kop)
                <option value="{{ $kop->id }}">{{ $kop->name }}</option>
            @endforeach
        </select>

        <select
            wire:model.live="selectedActorType"
            class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm shadow-2xs transition focus:border-brand-700 focus:outline-none dark:border-slate-700 dark:bg-slate-900"
        >
            <option value="">Semua Aktor</option>
            <option value="user">User</option>
            <option value="system">System</option>
            <option value="webhook">Webhook</option>
        </select>
    </section>

    {{-- Tabel Jejak Audit Read-Only --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Audit Log</h2>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500 dark:bg-slate-800">Read-Only</span>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[54rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">Waktu (WIB)</th>
                        <th class="pb-2.5 pe-3 font-semibold">Aktor</th>
                        <th class="pb-2.5 pe-3 font-semibold">Aksi</th>
                        <th class="pb-2.5 pe-3 font-semibold">Target</th>
                        <th class="pb-2.5 pe-3 font-semibold">Lingkup</th>
                        <th class="pb-2.5 font-semibold">Payload</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($this->logs as $log)
                        @php($payloadText = is_array($log->new_values) ? (string) json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : (string) $log->new_values)
                        <tr wire:key="audit-row-{{ $log->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pe-3 font-mono text-[11px] text-slate-500 tabular-nums">
                                {{ optional($log->created_at)?->setTimezone(config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$log->actor_type === 'webhook' ? 'pending' : ($log->actor_type === 'system' ? 'default' : 'active')">
                                    {{ strtoupper((string) $log->actor_type) }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 pe-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $log->action }}</td>
                            <td class="py-3 pe-3 font-mono text-slate-500">
                                {{ class_basename((string) $log->model_type) }}@if ($log->model_id)#{{ $log->model_id }}@endif
                            </td>
                            <td class="py-3 pe-3 font-medium text-slate-700 dark:text-slate-300">
                                {{ $log->koperasi_id !== null ? ($this->koperasiNames[$log->koperasi_id] ?? 'Unit #'.$log->koperasi_id) : 'Pusat' }}
                            </td>
                            <td class="max-w-[16rem] truncate py-3 font-mono text-[11px] text-slate-400" title="{{ $payloadText }}">
                                {{ $payloadText ?: '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6">
                                <x-empty-state title="Tidak ada catatan audit" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->logs->hasPages())
            <div class="mt-4">
                {{ $this->logs->links() }}
            </div>
        @endif
    </section>
</div>