<?php

namespace App\Http\Controllers\Koperasi;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\Complaint;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Modules\Reporting\Services\KoperasiSalesReportService;
use Carbon\Carbon;
use Illuminate\View\View;

/**
 * ============================================================================
 * CONTROLLER DASHBOARD OPERASIONAL KOPERASI (SIKOPMAS)
 * ============================================================================
 * Fungsi:
 *   Menyusun seluruh data nyata MariaDB untuk halaman Dashboard Koperasi:
 *   1. KPI Harian WIB (omzet hari ini vs kemarin + persentase pertumbuhan,
 *      proporsi POS vs Online, jumlah nota POS, pesanan online aktif, & stok kritis).
 *   2. Tren Penjualan 7 Hari Terakhir (POS vs Online) berbasis zona waktu WIB
 *      untuk grafik batang interaktif pada dashboard.
 *   3. Antrean 5 Pesanan Online aktif (eager load pelanggan & item — bebas N+1)
 *      dan 5 Produk Stok Menipis (<= 5 unit) untuk tindak lanjut cepat.
 *
 * Korelasi:
 *   - Rute       : `GET /koperasi/{koperasi:slug}/dashboard` (`koperasi.dashboard`).
 *   - Middleware : `auth:web`, `mfa`, `koperasi` (seluruh kueri otomatis terisolasi
 *                  pada tenant aktif melalui trait `BelongsToKoperasi`).
 *   - View       : `resources/views/koperasi/dashboard.blade.php`.
 * ============================================================================
 */
final class KoperasiDashboardController extends Controller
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

    public function __invoke(Koperasi $koperasi): View
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $todayWib = Carbon::now($tz);
        $todayStartUtc = $todayWib->copy()->startOfDay()->utc();
        $todayEndUtc = $todayWib->copy()->endOfDay()->utc();

        $yesterdayWib = $todayWib->copy()->subDay();
        $yesterdayStartUtc = $yesterdayWib->copy()->startOfDay()->utc();
        $yesterdayEndUtc = $yesterdayWib->copy()->endOfDay()->utc();

        // 1. Omzet & transaksi sah hari ini (WIB) — selaras dengan Modul Reporting
        $posToday = Sale::query()
            ->whereIn('status', KoperasiSalesReportService::VALID_POS_STATUSES)
            ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as tx_count')
            ->first();

        $onlineToday = Order::query()
            ->whereIn('status', KoperasiSalesReportService::VALID_ONLINE_STATUSES)
            ->whereBetween('created_at', [$todayStartUtc, $todayEndUtc])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as tx_count')
            ->first();

        // Omzet kemarin (WIB) untuk indikator persentase pertumbuhan harian
        $yesterdaySales = (int) Sale::query()
            ->whereIn('status', KoperasiSalesReportService::VALID_POS_STATUSES)
            ->whereBetween('created_at', [$yesterdayStartUtc, $yesterdayEndUtc])
            ->sum('total_amount')
            + (int) Order::query()
                ->whereIn('status', KoperasiSalesReportService::VALID_ONLINE_STATUSES)
                ->whereBetween('created_at', [$yesterdayStartUtc, $yesterdayEndUtc])
                ->sum('total_amount');

        $posTodaySales = (int) ($posToday->total_amount ?? 0);
        $posTodayTx = (int) ($posToday->tx_count ?? 0);
        $onlineTodaySales = (int) ($onlineToday->total_amount ?? 0);
        $onlineTodayTx = (int) ($onlineToday->tx_count ?? 0);
        $todaySales = $posTodaySales + $onlineTodaySales;

        $growthPct = $yesterdaySales > 0
            ? round((($todaySales - $yesterdaySales) / $yesterdaySales) * 100, 1)
            : null;

        $posSharePct = $todaySales > 0 ? (int) round(($posTodaySales / $todaySales) * 100) : 0;
        $onlineSharePct = $todaySales > 0 ? max(0, 100 - $posSharePct) : 0;

        // 2. Metrik Operasional Real-Time Tenant Aktif
        $ordersToProcess = Order::query()->whereIn('status', ['paid', 'processing'])->count();
        $ordersReady = Order::query()->where('status', 'ready')->count();

        $kpis = [
            'today_sales' => $todaySales,
            'today_transactions' => $posTodayTx + $onlineTodayTx,
            'today_pos_sales' => $posTodaySales,
            'today_pos_tx' => $posTodayTx,
            'today_online_sales' => $onlineTodaySales,
            'today_online_tx' => $onlineTodayTx,
            'growth_pct' => $growthPct,
            'pos_share_pct' => $posSharePct,
            'online_share_pct' => $onlineSharePct,
            'total_products' => Product::query()->count(),
            'low_stock_products' => Product::query()->where('stock', '<=', 5)->count(),
            'active_orders' => $ordersToProcess + $ordersReady,
            'orders_to_process' => $ordersToProcess,
            'orders_ready' => $ordersReady,
            'open_shifts' => CashierShift::query()->where('status', 'open')->count(),
            'pending_voids' => Sale::query()->where('status', 'void_requested')->count(),
            'open_complaints' => Complaint::query()->whereIn('status', ['open', 'processing'])->count(),
        ];

        // 3. Tren Penjualan 7 Hari Terakhir (POS vs Online) berbasis WIB
        $trend = $this->buildSevenDayTrend($todayWib, $tz);

        // 4. Antrean 5 Pesanan Online Aktif beserta ringkasan item (bebas N+1)
        $actionableOrders = Order::query()
            ->with([
                'customer:id,name,email',
                'items:id,order_id,product_name,quantity',
            ])
            ->whereIn('status', ['paid', 'processing', 'ready'])
            ->latest('id')
            ->limit(5)
            ->get();

        // 5. Daftar 5 Produk Stok Kritis (<= 5 unit) untuk restock cepat
        $lowStockItems = Product::query()
            ->with('unit:id,name')
            ->where('stock', '<=', 5)
            ->orderBy('stock')
            ->orderBy('name')
            ->limit(5)
            ->get(['id', 'unit_id', 'name', 'stock', 'is_available']);

        return view('koperasi.dashboard', [
            'koperasi' => $koperasi,
            'todayDate' => $todayWib->format('Y-m-d'),
            'todayLabel' => $todayWib->translatedFormat('d M Y'),
            'kpis' => $kpis,
            'trend' => $trend,
            'actionableOrders' => $actionableOrders,
            'lowStockItems' => $lowStockItems,
        ]);
    }

    /**
     * Menghitung deret omzet harian 7 hari terakhir (WIB) untuk grafik POS vs Online.
     * Pengelompokan dilakukan di PHP setelah konversi WIB agar 100% akurat lintas konfigurasi timezone DB.
     *
     * @return list<array{
     *     date: string,
     *     label: string,
     *     pos: int,
     *     online: int,
     *     pos_pct: int,
     *     online_pct: int,
     *     is_today: bool
     * }>
     */
    private function buildSevenDayTrend(Carbon $todayWib, string $tz): array
    {
        $startDayWib = $todayWib->copy()->subDays(6)->startOfDay();
        $rangeStartUtc = $startDayWib->copy()->utc();
        $rangeEndUtc = $todayWib->copy()->endOfDay()->utc();

        $buckets = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $startDayWib->copy()->addDays($i);
            $key = $day->format('Y-m-d');
            $buckets[$key] = [
                'date' => $key,
                'label' => $i === 6 ? 'Hari Ini' : (self::SHORT_DAYS[$day->dayOfWeek] ?? $day->format('D')),
                'pos' => 0,
                'online' => 0,
                'is_today' => $i === 6,
            ];
        }

        // Ambil total POS & Online dalam rentang 7 hari (2 kueri ringan hanya mengambil 2 kolom)
        $sales = Sale::query()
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
                'is_today' => $row['is_today'],
            ];
        }

        return $series;
    }
}
