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
 * CONTROLLER DASHBOARD OPERASIONAL KOPERASI
 * ============================================================================
 * Fungsi:
 *   Menyusun ringkasan eksekutif & operasional harian (WIB) untuk satu unit
 *   koperasi secara bersih di sisi controller (menghilangkan kueri mentah di Blade):
 *   1. KPI Omzet Hari Ini (gabungan POS + Online berstatus sah, 100% konsisten
 *      dengan `KoperasiSalesReportService::VALID_POS_STATUSES` & `VALID_ONLINE_STATUSES`).
 *   2. Jumlah Produk Aktif & Produk Stok Menipis/Habis (stok <= 5).
 *   3. Antrean Pesanan Online Aktif (`paid`, `processing`, `ready`), Shift Kasir
 *      Terbuka, Pengajuan Void (`void_requested`), dan Pengaduan Terbuka (`open`).
 *   4. Daftar ringkas 5 Pesanan Online terbaru yang perlu ditindaklanjuti &
 *      5 Produk dengan stok paling rendah sebagai alat pantau cepat saat demo/operasional.
 *
 * Korelasi:
 *   - Rute       : `GET /koperasi/{koperasi:slug}/dashboard` (`koperasi.dashboard`).
 *   - Middleware : `auth:web`, `mfa`, `koperasi` (seluruh kueri otomatis terisolasi
 *                  pada `koperasi_id` aktif melalui trait `BelongsToKoperasi`).
 *   - View       : `resources/views/koperasi/dashboard.blade.php`.
 * ============================================================================
 */
final class KoperasiDashboardController extends Controller
{
    public function __invoke(Koperasi $koperasi): View
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $todayWib = Carbon::now($tz);
        $startUtc = $todayWib->copy()->startOfDay()->utc();
        $endUtc = $todayWib->copy()->endOfDay()->utc();

        // 1. Omzet & jumlah transaksi sah hari ini (WIB) — konsisten dengan Modul Reporting
        $posToday = Sale::query()
            ->whereIn('status', KoperasiSalesReportService::VALID_POS_STATUSES)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as tx_count')
            ->first();

        $onlineToday = Order::query()
            ->whereIn('status', KoperasiSalesReportService::VALID_ONLINE_STATUSES)
            ->whereBetween('created_at', [$startUtc, $endUtc])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as tx_count')
            ->first();

        $posTodaySales = (int) ($posToday->total_amount ?? 0);
        $onlineTodaySales = (int) ($onlineToday->total_amount ?? 0);

        // 2. Metrik Operasional Real-Time Tenant Aktif
        $kpis = [
            'today_sales' => $posTodaySales + $onlineTodaySales,
            'today_transactions' => (int) ($posToday->tx_count ?? 0) + (int) ($onlineToday->tx_count ?? 0),
            'today_pos_sales' => $posTodaySales,
            'today_online_sales' => $onlineTodaySales,
            'total_products' => Product::query()->count(),
            'low_stock_products' => Product::query()->where('stock', '<=', 5)->count(),
            'active_orders' => Order::query()->whereIn('status', ['paid', 'processing', 'ready'])->count(),
            'open_shifts' => CashierShift::query()->where('status', 'open')->count(),
            'pending_voids' => Sale::query()->where('status', 'void_requested')->count(),
            'open_complaints' => Complaint::query()->whereIn('status', ['open', 'processing'])->count(),
        ];

        // 3. Antrean 5 Pesanan Online Aktif yang perlu segera diproses/diambil (bebas N+1)
        $actionableOrders = Order::query()
            ->with('customer:id,name,email')
            ->whereIn('status', ['paid', 'processing', 'ready'])
            ->latest('id')
            ->limit(5)
            ->get();

        // 4. Daftar 5 Produk dengan stok paling kritis (<= 5 unit) untuk restock cepat
        $lowStockItems = Product::query()
            ->with('unit:id,name')
            ->where('stock', '<=', 5)
            ->orderBy('stock')
            ->orderBy('name')
            ->limit(5)
            ->get(['id', 'unit_id', 'name', 'stock', 'is_available']);

        return view('koperasi.dashboard', [
            'koperasi' => $koperasi,
            'todayLabel' => $todayWib->format('d M Y'),
            'kpis' => $kpis,
            'actionableOrders' => $actionableOrders,
            'lowStockItems' => $lowStockItems,
        ]);
    }
}
