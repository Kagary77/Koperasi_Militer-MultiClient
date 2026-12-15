<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Koperasi;
use App\Modules\Reporting\Services\KoperasiSalesReportService;
use App\Services\Shared\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ============================================================================
 * CONTROLLER EKSPOR LAPORAN PENJUALAN KOPERASI (CSV & CETAK/PDF — UC-16)
 * ============================================================================
 * Fungsi:
 *   Menghasilkan keluaran laporan penjualan koperasi sesuai filter periode WIB
 *   dan kanal (`all`, `pos`, `online`):
 *   1. `csv()`      : Streaming CSV dengan UTF-8 BOM (agar terbuka rapi di Excel
 *                     Windows) dan sanitasi `safeCell()` pencegah CSV Formula Injection.
 *   2. `printPdf()` : Merender tampilan siap cetak/PDF (`reporting::koperasi.report-print`).
 *   Setiap aktivitas ekspor dicatat ke `audit_logs` beserta aktor Admin Koperasi.
 *
 * Korelasi:
 *   - Rute pemanggil : `koperasi.reports.export.csv` & `koperasi.reports.export.pdf`.
 *   - Layanan data   : `App\Modules\Reporting\Services\KoperasiSalesReportService`.
 *   - Otorisasi      : Middleware `auth:web`, `mfa`, `koperasi`, `role:admin_koperasi`.
 * ============================================================================
 */
final class KoperasiReportExportController extends Controller
{
    public function __construct(
        private KoperasiSalesReportService $reports,
        private AuditLogger $audit,
    ) {}

    /**
     * Mengunduh laporan penjualan dalam format CSV ramah Microsoft Excel Windows.
     */
    public function csv(Request $request, Koperasi $koperasi): StreamedResponse
    {
        [$start, $end, $channel] = $this->resolveFilter($request);
        $report = $this->reports->build($koperasi, $start, $end, $channel);

        $this->audit->record(
            action: 'report_exported_csv',
            modelType: Koperasi::class,
            modelId: $koperasi->id,
            oldValues: null,
            newValues: ['start' => $start, 'end' => $end, 'channel' => $channel],
            koperasiId: (int) $koperasi->id,
            userId: $request->user('web')?->id,
        );

        $filename = "laporan-penjualan-{$koperasi->slug}-{$start}-sd-{$end}.csv";

        return response()->streamDownload(function () use ($koperasi, $report): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM agar kolom dan karakter Rupiah terbuka rapi di Microsoft Excel Windows
            fwrite($out, "\xEF\xBB\xBF");

            // Blok ringkasan eksekutif di bagian atas lembar kerja CSV
            fputcsv($out, ['Laporan Penjualan Koperasi', $this->safeCell($koperasi->name)]);
            fputcsv($out, ['Periode (WIB)', "{$report['period']['start']} s/d {$report['period']['end']}"]);
            fputcsv($out, ['Kanal', strtoupper($report['period']['channel'])]);
            fputcsv($out, ['Total Omzet (Rp)', $report['summary']['total_sales']]);
            fputcsv($out, ['Total Transaksi', $report['summary']['total_transactions']]);
            fputcsv($out, ['Omzet POS (Rp)', $report['summary']['pos_sales']]);
            fputcsv($out, ['HPP POS (Rp)', $report['summary']['pos_cogs']]);
            fputcsv($out, ['Laba Kotor POS (Rp)', $report['summary']['pos_gross_profit']]);
            fputcsv($out, ['Omzet Online (Rp)', $report['summary']['online_sales']]);
            fputcsv($out, ['PPN Online (Rp)', $report['summary']['online_tax']]);
            fputcsv($out, ['Biaya Layanan & Platform Online (Rp)', $report['summary']['online_fee']]);
            fputcsv($out, []);

            // Header rincian transaksi harian
            fputcsv($out, ['Tanggal (WIB)', 'No. Referensi', 'Kanal', 'Metode', 'Status', 'Kasir / Pemesan', 'Total (Rp)']);

            foreach ($report['transactions'] as $row) {
                fputcsv($out, [
                    $row['date'],
                    $this->safeCell($row['reference']),
                    $row['channel'],
                    $row['payment_method'],
                    $row['status'],
                    $this->safeCell($row['actor_name']),
                    $row['total_amount'],
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Menampilkan tampilan laporan penjualan siap cetak / simpan sebagai PDF di browser.
     */
    public function printPdf(Request $request, Koperasi $koperasi): View
    {
        [$start, $end, $channel] = $this->resolveFilter($request);
        $report = $this->reports->build($koperasi, $start, $end, $channel);

        $this->audit->record(
            action: 'report_exported_pdf',
            modelType: Koperasi::class,
            modelId: $koperasi->id,
            oldValues: null,
            newValues: ['start' => $start, 'end' => $end, 'channel' => $channel],
            koperasiId: (int) $koperasi->id,
            userId: $request->user('web')?->id,
        );

        return view('reporting::koperasi.report-print', [
            'koperasi' => $koperasi,
            'report' => $report,
        ]);
    }

    /**
     * Memvalidasi & menormalkan filter tanggal (WIB) serta kanal ekspor.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveFilter(Request $request): array
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz)->format('Y-m-d');
        $defaultStart = now($tz)->startOfMonth()->format('Y-m-d');

        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
            'channel' => ['nullable', 'in:all,pos,online'],
        ]);

        $start = (string) ($validated['start'] ?? $defaultStart);
        $end = (string) ($validated['end'] ?? $today);

        // Jika tanggal akhir lebih awal dari tanggal mulai, selaraskan agar query tetap valid
        if ($end < $start) {
            $end = $start;
        }

        return [
            $start,
            $end,
            (string) ($validated['channel'] ?? 'all'),
        ];
    }

    /**
     * Mencegah CSV Formula Injection (`=`, `+`, `-`, `@`) saat berkas dibuka di Excel.
     */
    private function safeCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
