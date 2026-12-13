<?php

use App\Models\Koperasi;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new class extends Component
{
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
     * @return Collection<int, Koperasi>
     */
    #[Computed]
    public function units(): Collection
    {
        return Koperasi::query()
            ->withCount([
                'users as active_staff_count' => fn ($q) => $q->where('is_active', true),
                'products as products_count',
                'orders as orders_count',
            ])
            ->orderBy('name')
            ->get();
    }

    public function exportCsv(): StreamedResponse
    {
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);

        $rows = $this->units;

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Kode/Slug', 'Nama Koperasi', 'Status', 'Staf Aktif', 'Produk', 'Pesanan']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->slug,
                    $row->name,
                    $row->status,
                    $row->active_staff_count,
                    $row->products_count ?? 0,
                    $row->orders_count ?? 0,
                ]);
            }

            fclose($handle);
        }, 'laporan-konsolidasi-nasional-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
};
?>

<div class="space-y-6">
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <h2 class="text-base font-bold">Laporan Konsolidasi Nasional</h2>
            <p class="mt-1 text-xs text-slate-500">Rekapitulasi seluruh unit koperasi terregistrasi di bawah Portal Admin Pusat.</p>
        </div>

        <x-button type="button" wire:click="exportCsv">Unduh CSV Konsolidasi</x-button>
    </section>

    <section class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase text-slate-500">Total Unit Koperasi</p>
            <p class="mt-2 text-2xl font-bold">{{ $this->units->count() }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase text-slate-500">Unit Aktif</p>
            <p class="mt-2 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                {{ $this->units->where('status', 'active')->count() }}
            </p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase text-slate-500">Total Staf Aktif</p>
            <p class="mt-2 text-2xl font-bold">{{ $this->units->sum('active_staff_count') }}</p>
        </div>
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Unit Koperasi</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 pe-3 text-right">Staf Aktif</th>
                        <th class="py-2 pe-3 text-right">Produk</th>
                        <th class="py-2 text-right">Pesanan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @foreach ($this->units as $unit)
                        <tr wire:key="report-unit-{{ $unit->id }}">
                            <td class="py-3 pe-3">
                                <p class="font-bold">{{ $unit->name }}</p>
                                <p class="font-mono text-xs text-slate-500">{{ $unit->slug }}</p>
                            </td>
                            <td class="py-3 pe-3">
                                <x-status-badge :status="$unit->status === 'active' ? 'active' : 'inactive'">
                                    {{ strtoupper($unit->status) }}
                                </x-status-badge>
                            </td>
                            <td class="py-3 pe-3 text-right font-semibold">{{ $unit->active_staff_count }}</td>
                            <td class="py-3 pe-3 text-right">{{ $unit->products_count ?? 0 }}</td>
                            <td class="py-3 text-right">{{ $unit->orders_count ?? 0 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>