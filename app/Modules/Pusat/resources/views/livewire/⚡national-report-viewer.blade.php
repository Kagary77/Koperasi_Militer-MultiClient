<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: LAPORAN KONSOLIDASI NASIONAL (`pusat::national-report-viewer`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan rekapitulasi operasional lintas seluruh unit koperasi (status,
 *   staf aktif, produk, pesanan online) dan ekspor CSV UTF-8 BOM ramah Excel.
 *
 * Korelasi:
 *   - Model & Tabel : `App\Models\Koperasi` (`koperasis` beserta users, products, orders).
 *   - Keamanan CSV  : UTF-8 BOM + sanitasi `safeCell()` + pencatatan `AuditLogger`.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new class extends Component
{
    /**
     * Penjaga otorisasi sisi server: khusus Super Admin aktif.
     */
    public function booted(): void
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User && $user->isSuperAdmin() && $user->isActive(), 403);
    }

    /**
     * Rekap seluruh unit koperasi beserta metrik operasional (bebas N+1 via withCount).
     *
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

    /**
     * Mengunduh laporan konsolidasi nasional dalam format CSV (UTF-8 BOM + proteksi Formula Injection).
     */
    public function exportCsv(AuditLogger $audit): StreamedResponse
    {
        /** @var User $actor */
        $actor = Auth::guard('web')->user();
        abort_unless($actor instanceof User && $actor->isSuperAdmin() && $actor->isActive(), 403);

        $rows = $this->units;
        $dateWib = now((string) config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d');

        $audit->record(
            action: 'national_report_exported_csv',
            modelType: Koperasi::class,
            modelId: null,
            oldValues: null,
            newValues: [
                'date' => $dateWib,
                'total_units' => $rows->count(),
            ],
            koperasiId: null,
            userId: (int) $actor->id,
            actorType: 'user',
        );

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM agar berkas CSV terbuka rapi di Microsoft Excel Windows
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['Kode/Slug', 'Nama Koperasi', 'Surel Resmi', 'Status', 'Staf Aktif', 'Produk', 'Pesanan Online']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $this->safeCell((string) $row->slug),
                    $this->safeCell((string) $row->name),
                    $this->safeCell((string) ($row->email ?? '-')),
                    strtoupper((string) $row->status),
                    (int) $row->active_staff_count,
                    (int) ($row->products_count ?? 0),
                    (int) ($row->orders_count ?? 0),
                ]);
            }

            fclose($handle);
        }, "laporan-konsolidasi-nasional-{$dateWib}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Mencegah CSV Formula Injection jika sel diawali '=', '+', '-', atau '@'.
     */
    private function safeCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
};
?>

<div class="space-y-6">
    {{-- Header Ringkas + Ekspor CSV --}}
    <section class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Konsolidasi Nasional</h1>
            <p class="mt-0.5 text-xs text-slate-400">Rekap operasional lintas satuan</p>
        </div>

        <x-button type="button" wire:click="exportCsv">
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            <span>Ekspor CSV</span>
        </x-button>
    </section>

    {{-- 4 Kartu Ringkasan Minimalis --}}
    <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Unit</p>
            <p class="mt-2 text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white">{{ $this->units->count() }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Unit Aktif</p>
            <p class="mt-2 text-2xl font-extrabold text-emerald-600 tabular-nums dark:text-emerald-400">
                {{ $this->units->where('status', 'active')->count() }}
            </p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Staf Aktif</p>
            <p class="mt-2 text-2xl font-extrabold text-slate-900 tabular-nums dark:text-white">{{ $this->units->sum('active_staff_count') }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pesanan Online</p>
            <p class="mt-2 text-2xl font-extrabold text-brand-800 tabular-nums dark:text-brand-400">{{ $this->units->sum('orders_count') }}</p>
        </div>
    </section>

    {{-- Tabel Rekap Per Unit --}}
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[44rem] text-left text-xs">
                <thead class="border-b border-slate-100 text-[11px] uppercase tracking-wider text-slate-400 dark:border-slate-800">
                    <tr>
                        <th class="pb-2.5 pe-3 font-semibold">Unit Koperasi</th>
                        <th class="pb-2.5 pe-3 font-semibold">Status</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Staf</th>
                        <th class="pb-2.5 pe-3 text-right font-semibold">Produk</th>
                        <th class="pb-2.5 text-right font-semibold">Pesanan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @forelse ($this->units as $unit)
                        <tr wire:key="report-unit-{{ $unit->id }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3.5 pe-3">
                                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $unit->name }}</p>
                                <p class="font-mono text-[11px] text-slate-400">{{ $unit->slug }}</p>
                            </td>
                            <td class="py-3.5 pe-3">
                                <x-status-badge :status="$unit->status === 'active' ? 'active' : 'inactive'">
                                    {{ $unit->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                </x-status-badge>
                            </td>
                            <td class="py-3.5 pe-3 text-right font-semibold text-slate-800 tabular-nums dark:text-slate-200">{{ $unit->active_staff_count }}</td>
                            <td class="py-3.5 pe-3 text-right text-slate-600 tabular-nums dark:text-slate-300">{{ $unit->products_count ?? 0 }}</td>
                            <td class="py-3.5 text-right font-bold text-slate-900 tabular-nums dark:text-white">{{ $unit->orders_count ?? 0 }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6">
                                <x-empty-state title="Belum ada unit koperasi" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>