{{--
============================================================================
TEMPLAT CETAK / PDF LAPORAN PENJUALAN KOPERASI (Modul Reporting — UC-16)
============================================================================
Fungsi:
  Halaman cetak bersih siap simpan ke PDF melalui `window.print()` browser,
  menampilkan ringkasan omzet, HPP & laba kotor POS, rincian PPN/biaya online,
  10 produk terlaris, serta tabel seluruh transaksi sah pada periode WIB terpilih.

Korelasi:
  - Controller pemanggil : `KoperasiReportExportController@printPdf` (`koperasi.reports.export.pdf`)
  - Sumber data          : `KoperasiSalesReportService::build()`
============================================================================
--}}

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
    $summary = $report['summary'];
    $topProducts = $report['top_products'];
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Penjualan — {{ $koperasi->name }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; color: #0f172a; margin: 0; padding: 24px; font-size: 12px; }
        .container { max-width: 900px; margin: 0 auto; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 14px; margin: 20px 0 6px; }
        .meta { color: #475569; margin-bottom: 16px; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
        .card { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; }
        .card-label { font-size: 10px; text-transform: uppercase; color: #64748b; }
        .card-value { font-size: 15px; font-weight: 700; margin-top: 4px; }
        .card-sub { font-size: 10px; color: #64748b; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; }
        .right { text-align: right; }
        .no-print { margin-bottom: 16px; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="container">
        <div class="no-print">
            <button type="button" onclick="window.print()" style="padding: 8px 16px; font-weight: 600; cursor: pointer;">
                Cetak / Simpan sebagai PDF
            </button>
        </div>

        <h1>Laporan Penjualan — {{ $koperasi->name }}</h1>
        <p class="meta">
            Periode: {{ $report['period']['start'] }} s/d {{ $report['period']['end'] }} ·
            Kanal: {{ strtoupper($report['period']['channel']) }} ·
            Dicetak: {{ now($tz)->format('d/m/Y H:i') }} WIB
        </p>

        {{-- Kartu Ringkasan Keuangan --}}
        <div class="grid">
            <div class="card">
                <div class="card-label">Total Omzet</div>
                <div class="card-value">Rp {{ number_format((int) $summary['total_sales'], 0, ',', '.') }}</div>
                <div class="card-sub">{{ (int) $summary['total_transactions'] }} transaksi sah</div>
            </div>
            <div class="card">
                <div class="card-label">Penjualan POS</div>
                <div class="card-value">Rp {{ number_format((int) $summary['pos_sales'], 0, ',', '.') }}</div>
                <div class="card-sub">{{ (int) $summary['pos_transactions'] }} transaksi POS</div>
            </div>
            <div class="card">
                <div class="card-label">Laba Kotor POS</div>
                <div class="card-value">Rp {{ number_format((int) $summary['pos_gross_profit'], 0, ',', '.') }}</div>
                <div class="card-sub">HPP: Rp {{ number_format((int) $summary['pos_cogs'], 0, ',', '.') }}</div>
            </div>
            <div class="card">
                <div class="card-label">Penjualan Online</div>
                <div class="card-value">Rp {{ number_format((int) $summary['online_sales'], 0, ',', '.') }}</div>
                <div class="card-sub">
                    {{ (int) $summary['online_transactions'] }} pesanan · PPN Rp {{ number_format((int) $summary['online_tax'], 0, ',', '.') }}
                </div>
            </div>
        </div>

        {{-- Tabel 10 Produk Terlaris --}}
        @if ($topProducts !== [])
            <h2>10 Produk Terlaris</h2>
            <table>
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="right">Qty Terjual</th>
                        <th class="right">Total Pendapatan (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($topProducts as $item)
                        <tr>
                            <td>{{ $item['product_name'] }}</td>
                            <td class="right">{{ (int) $item['quantity'] }}</td>
                            <td class="right">{{ number_format((int) $item['revenue'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- Tabel Rincian Transaksi --}}
        <h2>Rincian Transaksi ({{ count($report['transactions']) }})</h2>
        <table>
            <thead>
                <tr>
                    <th>Tanggal (WIB)</th>
                    <th>Referensi</th>
                    <th>Kanal</th>
                    <th>Metode</th>
                    <th>Status</th>
                    <th>Kasir / Pemesan</th>
                    <th class="right">Total (Rp)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['transactions'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['reference'] }}</td>
                        <td>{{ $row['channel'] }}</td>
                        <td>{{ $row['payment_method'] }}</td>
                        <td>{{ strtoupper($row['status']) }}</td>
                        <td>{{ $row['actor_name'] }}</td>
                        <td class="right">{{ number_format((int) $row['total_amount'], 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: #64748b;">Tidak ada transaksi pada periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>