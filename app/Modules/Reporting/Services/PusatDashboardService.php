<?php

namespace App\Modules\Reporting\Services;

use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Sale;
use Carbon\Carbon;

/**
 * ============================================================================
 * LAYANAN AGREGASI DASHBOARD NASIONAL PUSAT (Modul Reporting — SIKOPMAS)
 * ============================================================================
 * Fungsi:
 *   Menghasilkan ringkasan konsolidasi nasional lintas seluruh unit koperasi:
 *   1. KPI Nasional: total omzet, jumlah transaksi sah, perbandingan POS vs Online,
 *      jumlah unit aktif/ditangguhkan, serta total anggota terdaftar.
 *   2. Peringkat Kinerja Unit Koperasi terurut dari omzet tertinggi.
 *   3. Tren Penjualan Nasional 7 Hari (POS vs Online) berbasis WIB menuju `$endDate`
 *      untuk grafik batang interaktif pada Dashboard Pusat.
 *
 * Korelasi:
 *   - Tabel DB : `koperasis`, `sales`, `orders`, `customers` (tanpa global scope tenant).
 *   - Konsumen : Komponen Livewire `reporting::pusat-dashboard` & halaman laporan Pusat.
 * ============================================================================
 */
final class PusatDashboardService
{
    /** @var array<int, string> */
    private const SHORT_DAYS = [
        0 => 'Min',
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
    ];

    /**
     * Menghasilkan ringkasan eksekutif nasional, tren 7 hari, dan peringkat seluruh koperasi.
     *
     * @return array{
     *     period: array{start: string, end: string},
     *     kpis: array{
     *         total_koperasi: int,
     *         active_koperasi: int,
     *         suspended_koperasi: int,
     *         total_customers: int,
     *         national_sales: int,
     *         national_transactions: int,
     *         pos_sales: int,
     *         online_sales: int,
     *         pos_share_pct: int,
     *         online_share_pct: int
     *     },
     *     trend: list<array{
     *         date: string,
     *         label: string,
     *         pos: int,
     *         online: int,
     *         pos_pct: int,
     *         online_pct: int,
     *         is_latest: bool
     *     }>,
     *     ranking: list<array{
     *         id: int,
     *         name: string,
     *         slug: string,
     *         status: string,
     *         pos_sales: int,
     *         online_sales: int,
     *         total_sales: int,
     *         total_transactions: int
     *     }>
     * }
     */
    public function summary(string $startDate, string $endDate): array
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');

        $startUtc = Carbon::createFromFormat('Y-m-d', $startDate, $tz)->startOfDay()->utc();
        $endWib = Carbon::createFromFormat('Y-m-d', $endDate, $tz);
        $endUtc = $endWib->copy()->endOfDay()->utc();

        $koperasis = Koperasi::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'status']);

        $posByKoperasi = Sale::query()
            ->withoutGlobalScope('koperasi')
            ->whereIn('status', KoperasiSalesReportService::VALID_POS_STATUSES)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->selectRaw('koperasi_id, COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as tx_count')
            ->groupBy('koperasi_id')
            ->get()
            ->keyBy('koperasi_id');

        $onlineByKoperasi = Order::query()
            ->withoutGlobalScope('koperasi')
            ->whereIn('status', KoperasiSalesReportService::VALID_ONLINE_STATUSES)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->selectRaw('koperasi_id, COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as tx_count')
            ->groupBy('koperasi_id')
            ->get()
            ->keyBy('koperasi_id');

        $totalPosSales = 0;
        $totalOnlineSales = 0;
        $totalTransactions = 0;
        $ranking = [];

        foreach ($koperasis as $kop) {
            $posRow = $posByKoperasi->get($kop->id);
            $onlineRow = $onlineByKoperasi->get($kop->id);

            $posSales = $posRow ? (int) $posRow->total_amount : 0;
            $posTx = $posRow ? (int) $posRow->tx_count : 0;

            $onlineSales = $onlineRow ? (int) $onlineRow->total_amount : 0;
            $onlineTx = $onlineRow ? (int) $onlineRow->tx_count : 0;

            $totalPosSales += $posSales;
            $totalOnlineSales += $onlineSales;
            $totalTransactions += ($posTx + $onlineTx);

            $ranking[] = [
                'id' => (int) $kop->id,
                'name' => (string) $kop->name,
                'slug' => (string) $kop->slug,
                'status' => (string) $kop->status,
                'pos_sales' => $posSales,
                'online_sales' => $onlineSales,
                'total_sales' => $posSales + $onlineSales,
                'total_transactions' => $posTx + $onlineTx,
            ];
        }

        usort($ranking, fn (array $a, array $b): int => $b['total_sales'] <=> $a['total_sales']);

        $activeCount = $koperasis->where('status', 'active')->count();
        $nationalSales = $totalPosSales + $totalOnlineSales;
        $posSharePct = $nationalSales > 0 ? (int) round(($totalPosSales / $nationalSales) * 100) : 0;
        $onlineSharePct = $nationalSales > 0 ? max(0, 100 - $posSharePct) : 0;

        return [
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
            ],
            'kpis' => [
                'total_koperasi' => $koperasis->count(),
                'active_koperasi' => $activeCount,
                'suspended_koperasi' => $koperasis->count() - $activeCount,
                'total_customers' => Customer::query()->count(),
                'national_sales' => $nationalSales,
                'national_transactions' => $totalTransactions,
                'pos_sales' => $totalPosSales,
                'online_sales' => $totalOnlineSales,
                'pos_share_pct' => $posSharePct,
                'online_share_pct' => $onlineSharePct,
            ],
            'trend' => $this->buildNationalSevenDayTrend($endWib, $tz),
            'ranking' => $ranking,
        ];
    }

    /**
     * Menghitung tren omzet nasional 7 hari (WIB) sampai `$endWib` untuk grafik batang POS vs Online.
     *
     * @return list<array{
     *     date: string,
     *     label: string,
     *     pos: int,
     *     online: int,
     *     pos_pct: int,
     *     online_pct: int,
     *     is_latest: bool
     * }>
     */
    private function buildNationalSevenDayTrend(Carbon $endWib, string $tz): array
    {
        $startDayWib = $endWib->copy()->subDays(6)->startOfDay();
        $rangeStartUtc = $startDayWib->copy()->utc();
        $rangeEndUtc = $endWib->copy()->endOfDay()->utc();
        $todayKey = now($tz)->format('Y-m-d');

        $buckets = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $startDayWib->copy()->addDays($i);
            $key = $day->format('Y-m-d');
            $buckets[$key] = [
                'date' => $key,
                'label' => $key === $todayKey ? 'Hari Ini' : (self::SHORT_DAYS[$day->dayOfWeek] ?? $day->format('D')),
                'pos' => 0,
                'online' => 0,
                'is_latest' => $i === 6,
            ];
        }

        $sales = Sale::query()
            ->withoutGlobalScope('koperasi')
            ->whereIn('status', KoperasiSalesReportService::VALID_POS_STATUSES)
            ->whereBetween('created_at', [$rangeStartUtc, $rangeEndUtc])
            ->get(['total_amount', 'created_at']);

        foreach ($sales as $sale) {
            $key = $sale->created_at?->setTimezone($tz)->format('Y-m-d');
            if ($key !== null && isset($buckets[$key])) {
                $buckets[$key]['pos'] += (int) $sale->total_amount;
            }
        }

        $orders = Order::query()
            ->withoutGlobalScope('koperasi')
            ->whereIn('status', KoperasiSalesReportService::VALID_ONLINE_STATUSES)
            ->whereBetween('created_at', [$rangeStartUtc, $rangeEndUtc])
            ->get(['total_amount', 'created_at']);

        foreach ($orders as $order) {
            $key = $order->created_at?->setTimezone($tz)->format('Y-m-d');
            if ($key !== null && isset($buckets[$key])) {
                $buckets[$key]['online'] += (int) $order->total_amount;
            }
        }

        $maxVal = 0;
        foreach ($buckets as $row) {
            $maxVal = max($maxVal, $row['pos'], $row['online']);
        }

        $series = [];
        foreach ($buckets as $row) {
            $series[] = [
                'date' => $row['date'],
                'label' => $row['label'],
                'pos' => $row['pos'],
                'online' => $row['online'],
                'pos_pct' => $maxVal > 0 && $row['pos'] > 0 ? max(8, (int) round(($row['pos'] / $maxVal) * 100)) : 4,
                'online_pct' => $maxVal > 0 && $row['online'] > 0 ? max(8, (int) round(($row['online'] / $maxVal) * 100)) : 4,
                'is_latest' => $row['is_latest'],
            ];
        }

        return $series;
    }
}
