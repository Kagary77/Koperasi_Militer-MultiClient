<?php

namespace App\Modules\Reporting\Services;

use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Sale;
use Carbon\Carbon;

final class PusatDashboardService
{
    /**
     * Menghasilkan ringkasan eksekutif nasional dan peringkat kinerja seluruh koperasi.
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
     *         online_sales: int
     *     },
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
        $endUtc = Carbon::createFromFormat('Y-m-d', $endDate, $tz)->endOfDay()->utc();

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
                'national_sales' => $totalPosSales + $totalOnlineSales,
                'national_transactions' => $totalTransactions,
                'pos_sales' => $totalPosSales,
                'online_sales' => $totalOnlineSales,
            ],
            'ranking' => $ranking,
        ];
    }
}
