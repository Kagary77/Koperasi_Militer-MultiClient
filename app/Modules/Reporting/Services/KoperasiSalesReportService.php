<?php

namespace App\Modules\Reporting\Services;

use App\Models\Koperasi;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * ============================================================================
 * LAYANAN AGREGASI LAPORAN PENJUALAN KOPERASI (Modul Reporting — UC-16)
 * ============================================================================
 * Fungsi:
 *   Sumber kebenaran tunggal untuk perhitungan omzet, transaksi sah, HPP &
 *   laba kotor POS, rincian PPN/biaya online, 10 produk terlaris, dan daftar
 *   transaksi gabungan (POS + Online) pada rentang tanggal WIB tertentu.
 *
 * Aturan Bisnis Penting (Untuk Penjelasan Demo):
 *   1. Konversi Zona Waktu: Filter tanggal input berbasis WIB (`Asia/Jakarta`)
 *      dikonversi ke batas UTC (`startOfDay()->utc()` s.d. `endOfDay()->utc()`)
 *      agar akurat terhadap kolom `created_at` UTC di MariaDB.
 *   2. Status Sah:
 *      - POS    : `paid`, `void_requested` (transaksi `open`, `cancelled`, `voided`,
 *                 `refunded` otomatis dikecualikan dari omzet).
 *      - Online : `paid`, `processing`, `ready`, `completed` (transaksi `pending_payment`
 *                 dan `cancelled` dikecualikan).
 *   3. Akurasi HPP POS: Dihitung dari `sale_items.cost_snapshot * quantity`
 *      sehingga perubahan harga beli produk di masa depan tidak merusak laporan historis.
 *
 * Korelasi:
 *   - Tabel DB : `sales`, `sale_items`, `orders`, `order_items`, `users`, `customers`.
 *   - Konsumen : `reporting::sales-report`, `KoperasiReportExportController`,
 *                `KoperasiDashboardController`, dan `DailyReportSnapshotService`.
 * ============================================================================
 */
final class KoperasiSalesReportService
{
    /** @var list<string> */
    public const VALID_POS_STATUSES = ['paid', 'void_requested'];

    /** @var list<string> */
    public const VALID_ONLINE_STATUSES = ['paid', 'processing', 'ready', 'completed'];

    /**
     * Menghasilkan data laporan penjualan terstruktur untuk satu koperasi pada rentang tanggal WIB.
     *
     * @return array{
     *     period: array{start: string, end: string, channel: string},
     *     summary: array{
     *         total_sales: int,
     *         total_transactions: int,
     *         pos_sales: int,
     *         pos_transactions: int,
     *         pos_cogs: int,
     *         pos_gross_profit: int,
     *         online_sales: int,
     *         online_transactions: int,
     *         online_tax: int,
     *         online_fee: int
     *     },
     *     top_products: list<array{product_name: string, quantity: int, revenue: int}>,
     *     transactions: list<array{
     *         date: string,
     *         reference: string,
     *         channel: string,
     *         payment_method: string,
     *         status: string,
     *         actor_name: string,
     *         total_amount: int
     *     }>
     * }
     */
    public function build(
        Koperasi $koperasi,
        string $startDate,
        string $endDate,
        string $channel = 'all',
    ): array {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $channel = in_array($channel, ['all', 'pos', 'online'], true) ? $channel : 'all';

        // Konversi rentang harian WIB menjadi jendela waktu UTC untuk query index `created_at`
        $startUtc = Carbon::createFromFormat('Y-m-d', $startDate, $tz)->startOfDay()->utc();
        $endUtc = Carbon::createFromFormat('Y-m-d', $endDate, $tz)->endOfDay()->utc();

        $includePos = in_array($channel, ['all', 'pos'], true);
        $includeOnline = in_array($channel, ['all', 'online'], true);

        $sales = $includePos
            ? Sale::query()
                ->withoutGlobalScope('koperasi')
                ->with(['user:id,name', 'items'])
                ->where('koperasi_id', $koperasi->id)
                ->whereIn('status', self::VALID_POS_STATUSES)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->orderByDesc('created_at')
                ->get()
            : new Collection;

        $orders = $includeOnline
            ? Order::query()
                ->withoutGlobalScope('koperasi')
                ->with(['customer:id,name', 'items'])
                ->where('koperasi_id', $koperasi->id)
                ->whereIn('status', self::VALID_ONLINE_STATUSES)
                ->whereBetween('created_at', [$startUtc, $endUtc])
                ->orderByDesc('created_at')
                ->get()
            : new Collection;

        $posSales = (int) $sales->sum('total_amount');
        $posTransactions = $sales->count();
        $posCogs = 0;

        /** @var array<string, array{product_name: string, quantity: int, revenue: int}> $productTotals */
        $productTotals = [];
        $transactions = [];

        // 1. Agregasi transaksi POS (omzet, HPP dari cost_snapshot, & produk terlaris)
        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                /** @var SaleItem $item */
                $posCogs += (int) $item->cost_snapshot * (int) $item->quantity;
                $this->accumulateProduct($productTotals, (string) $item->product_name, (int) $item->quantity, (int) $item->subtotal);
            }

            $transactions[] = [
                'timestamp' => $sale->created_at?->getTimestamp() ?? 0,
                'date' => $sale->created_at?->setTimezone($tz)->format('Y-m-d H:i') ?? '-',
                'reference' => (string) $sale->invoice_number,
                'channel' => 'POS',
                'payment_method' => strtoupper((string) $sale->payment_method),
                'status' => (string) $sale->status,
                'actor_name' => (string) ($sale->user?->name ?? '-'),
                'total_amount' => (int) $sale->total_amount,
            ];
        }

        // 2. Agregasi pesanan Online (omzet, PPN nasional, biaya layanan, & produk terlaris)
        $onlineSales = (int) $orders->sum('total_amount');
        $onlineTransactions = $orders->count();
        $onlineTax = (int) $orders->sum('total_tax');
        $onlineFee = (int) $orders->sum('total_fee');

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                /** @var OrderItem $item */
                $this->accumulateProduct($productTotals, (string) $item->product_name, (int) $item->quantity, (int) $item->subtotal);
            }

            $transactions[] = [
                'timestamp' => $order->created_at?->getTimestamp() ?? 0,
                'date' => $order->created_at?->setTimezone($tz)->format('Y-m-d H:i') ?? '-',
                'reference' => (string) $order->order_number,
                'channel' => 'ONLINE',
                'payment_method' => 'QRIS',
                'status' => (string) $order->status,
                'actor_name' => (string) ($order->customer?->name ?? 'Anggota'),
                'total_amount' => (int) $order->total_amount,
            ];
        }

        // Urutkan transaksi gabungan terbaru -> terlama, lalu hapus kunci pembantu `timestamp`
        usort($transactions, fn (array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $cleanTransactions = array_map(function (array $row): array {
            unset($row['timestamp']);

            return $row;
        }, $transactions);

        // Urutkan produk terlaris berdasarkan total pendapatan tertinggi (Top 10)
        usort($productTotals, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return [
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
                'channel' => $channel,
            ],
            'summary' => [
                'total_sales' => $posSales + $onlineSales,
                'total_transactions' => $posTransactions + $onlineTransactions,
                'pos_sales' => $posSales,
                'pos_transactions' => $posTransactions,
                'pos_cogs' => $posCogs,
                'pos_gross_profit' => $posSales - $posCogs,
                'online_sales' => $onlineSales,
                'online_transactions' => $onlineTransactions,
                'online_tax' => $onlineTax,
                'online_fee' => $onlineFee,
            ],
            'top_products' => array_slice(array_values($productTotals), 0, 10),
            'transactions' => $cleanTransactions,
        ];
    }

    /**
     * Mengakumulasi jumlah terjual & pendapatan per nama produk (gabungan POS & Online).
     *
     * @param  array<string, array{product_name: string, quantity: int, revenue: int}>  $bucket
     */
    private function accumulateProduct(array &$bucket, string $name, int $qty, int $revenue): void
    {
        if (! isset($bucket[$name])) {
            $bucket[$name] = [
                'product_name' => $name,
                'quantity' => 0,
                'revenue' => 0,
            ];
        }

        $bucket[$name]['quantity'] += $qty;
        $bucket[$name]['revenue'] += $revenue;
    }
}
