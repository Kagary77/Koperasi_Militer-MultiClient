<?php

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

    public string $selectedAction = '';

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

    public function updatedSelectedAction(): void
    {
        $this->resetPage();
    }

    /**
     * @return Collection<int, Koperasi>
     */
    #[Computed]
    public function koperasis(): Collection
    {
        return Koperasi::query()->orderBy('name')->get();
    }

    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return AuditLog::query()
            ->when($this->selectedKoperasiId !== '', fn ($q) => $q->where('koperasi_id', (int) $this->selectedKoperasiId))
            ->when($this->selectedAction !== '', fn ($q) => $q->where('action', $this->selectedAction))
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
    <section class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-3 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cari aksi atau model audit…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            />
        </div>
        <div>
            <select
                wire:model.live="selectedKoperasiId"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            >
                <option value="">Semua Unit Koperasi / Pusat</option>
                @foreach ($this->koperasis as $kop)
                    <option value="{{ $kop->id }}">{{ $kop->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <input
                type="text"
                wire:model.live.debounce.300ms="selectedAction"
                placeholder="Filter nama aksi (mis. koperasi_created)…"
                class="min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm dark:border-slate-600 dark:bg-slate-800"
            />
        </div>
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold">Jejak Audit Lintas Tenant (Read-Only)</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full min-w-[48rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Waktu</th>
                        <th class="py-2 pe-3">Aksi</th>
                        <th class="py-2 pe-3">Target</th>
                        <th class="py-2 pe-3">Tenant ID</th>
                        <th class="py-2">Ringkasan Perubahan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->logs as $log)
                        <tr wire:key="audit-row-{{ $log->id }}">
                            <td class="py-3 pe-3 font-mono text-xs text-slate-500">
                                {{ optional($log->created_at)->format('Y-m-d H:i:s') }}
                            </td>
                            <td class="py-3 pe-3 font-mono text-xs font-semibold">{{ $log->action }}</td>
                            <td class="py-3 pe-3 font-mono text-xs text-slate-600 dark:text-slate-300">
                                {{ class_basename((string) $log->model_type) }} #{{ $log->model_id }}
                            </td>
                            <td class="py-3 pe-3 font-mono text-xs">{{ $log->koperasi_id ?? 'PUSAT' }}</td>
                            <td class="py-3 font-mono text-xs text-slate-500">
                                {{ is_array($log->new_values) ? json_encode($log->new_values) : (string) $log->new_values }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6">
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