<?php

/**
 * ============================================================================
 * KOMPONEN LIVEWIRE: LAPORAN KONSOLIDASI NASIONAL (`pusat::national-report-viewer`)
 * ============================================================================
 * Fungsi:
 *   Menampilkan rekapitulasi operasional lintas seluruh unit koperasi (status,
 *   jumlah staf aktif, jumlah katalog produk, jumlah pesanan online) dan
 *   menyediakan ekspor CSV kompatibel Microsoft Excel Windows.
 *
 * Korelasi:
 *   - Model & Tabel : App\Models\Koperasi (`koperasis` beserta relasi users, products, orders).
 *   - Keamanan CSV  : Menggunakan UTF-8 BOM dan sanitasi cell (`safeCell`) untuk mencegah
 *                     CSV Formula Injection, serta mencatat ekspor via AuditLogger.
 *   - Beriringan    : Melengkapi `reporting::pusat-dashboard` (KPI omzet & peringkat penjualan).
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
     * Mengunduh laporan konsolidasi nasional dalam format CSV (UTF-8 BOM + proteksi Formula Injection)
     * serta mencatat aksi ekspor pada `audit_logs`.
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

            // UTF-8 BOM agar berkas CSV terbuka langsung dengan kolom & karakter rapi di Excel Windows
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
     * Mencegah CSV Formula Injection jika nama unit diawali karakter '=', '+', '-', atau '@'.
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
    {{-- Header Laporan & Tombol Ekspor CSV --}}
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <h2 class="text-base font-bold">Laporan Konsolidasi Nasional</h2>
            <p class="mt-1 text-xs text-slate-500">Rekapitulasi operasional seluruh unit koperasi terregistrasi di bawah Portal Admin Pusat.</p>
        </div>

        <x-button type="button" wire:click="exportCsv">Unduh CSV Konsolidasi (Excel)</x-button>
    </section>

    {{-- Kartu Ringkasan Eksekutif --}}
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

    {{-- Tabel Rekap Per Unit Koperasi --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[46rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500 dark:border-slate-800">
                    <tr>
                        <th class="py-2 pe-3">Unit Koperasi</th>
                        <th class="py-2 pe-3">Status</th>
                        <th class="py-2 pe-3 text-right">Staf Aktif</th>
                        <th class="py-2 pe-3 text-right">Produk</th>
                        <th class="py-2 text-right">Pesanan Online</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->units as $unit)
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
                    @empty
                        <tr>
                            <td colspan="5" class="py-6">
                                <x-empty-state title="Belum ada unit koperasi" description="Data konsolidasi akan tampil setelah unit koperasi didaftarkan." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>