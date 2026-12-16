<?php

namespace App\Modules\Reporting\Services;

use App\Models\Koperasi;
use App\Models\Order;
use App\Models\ReportSnapshot;
use App\Models\Sale;
use Carbon\Carbon;

/**
 * ============================================================================
 * LAYANAN SNAPSHOT LAPORAN HARIAN IDEMPOTEN (Modul Reporting)
 * ============================================================================
 * Fungsi:
 *   Menghitung dan membekukan ringkasan transaksi harian (WIB) per unit
 *   koperasi ke tabel `report_snapshots` agar dashboard konsolidasi nasional
 *   Admin Pusat tetap cepat meskipun jumlah transaksi historis terus membesar.
 *
 * Idempotensi:
 *   Menjalankan ulang `generateForKoperasi()` atau perintah Artisan
 *   `php artisan reports:snapshot-daily --date=YYYY-MM-DD` pada tanggal yang
 *   sama akan memperbarui baris snapshot yang sudah ada (unique `koperasi_id + date`),
 *   tanpa pernah membuat baris duplikat.
 *
 * Korelasi:
 *   - Scheduler : `App\Console\Commands\SnapshotDailyReportsCommand` (`reports:snapshot-daily`).
 *   - Konsumen  : `App\Modules\Reporting\Services\PusatDashboardService` & laporan Pusat.
 *   - Tabel DB  : `report_snapshots`, `sales`, `orders`, `koperasis`.
 * ============================================================================
 */
final class DailyReportSnapshotService
{
    /**
     * Menghitung dan menyimpan/memperbarui snapshot penjualan 1 hari (WIB) untuk 1 koperasi.
     */
    public function generateForKoperasi(Koperasi $koperasi, string $date): ReportSnapshot
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $startUtc = Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay()->utc();
        $endUtc = Carbon::createFromFormat('Y-m-d', $date, $tz)->endOfDay()->utc();

        $posQuery = Sale::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->whereIn('status', KoperasiSalesReportService::VALID_POS_STATUSES)
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $posTotal = (int) (clone $posQuery)->sum('total_amount');
        $posCount = (clone $posQuery)->count();

        $onlineQuery = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->whereIn('status', KoperasiSalesReportService::VALID_ONLINE_STATUSES)
            ->whereBetween('created_at', [$startUtc, $endUtc]);

        $onlineTotal = (int) (clone $onlineQuery)->sum('total_amount');
        $onlineCount = (clone $onlineQuery)->count();
        $activeCustomers = (int) (clone $onlineQuery)->distinct('customer_id')->count('customer_id');

        // Bypass global scope secara aman agar upsert tetap konsisten jika dipanggil di dalam KoperasiContext
        $snapshot = ReportSnapshot::query()
            ->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $koperasi->id)
            ->whereDate('date', $date)
            ->first() ?? new ReportSnapshot;

        $snapshot->forceFill([
            'koperasi_id' => $koperasi->id,
            'date' => $date,
            'total_sales' => $posTotal + $onlineTotal,
            'total_transactions' => $posCount + $onlineCount,
            'total_online_orders' => $onlineCount,
            'total_pos_orders' => $posCount,
            'total_active_customers' => $activeCustomers,
            'created_at' => $snapshot->created_at ?? now(),
        ])->save();

        return $snapshot;
    }

    /**
     * Menghasilkan snapshot harian untuk seluruh unit koperasi berstatus `active`.
     */
    public function generateForAllActive(string $date): int
    {
        $count = 0;

        Koperasi::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->each(function (Koperasi $koperasi) use ($date, &$count): void {
                $this->generateForKoperasi($koperasi, $date);
                $count++;
            });

        return $count;
    }
}
