{{--
============================================================================
CETAK STRUK THERMAL 80MM TRANSAKSI POS (app/Modules/Pos/resources/views/koperasi/receipt.blade.php)
============================================================================
Fungsi:
  Templat struk belanja ramah printer thermal (lebar 78mm, font monospace)
  untuk transaksi POS Tunai maupun QRIS Xendit, lengkap dengan tombol cetak
  browser (`window.print()`) yang otomatis disembunyikan saat dicetak.

Korelasi:
  - Rute pemanggil : app/Modules/Pos/routes/koperasi.php (`koperasi.pos.receipt`)
  - Variabel masuk : `$koperasi`, `$sale` (eager load `items`, `user`), dan `$payment` (opsional QRIS)
============================================================================
--}}

@php
    $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
@endphp

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $sale->invoice_number }}</title>
    <style>
        body { font-family: monospace; font-size: 12px; color: #111; margin: 0; padding: 12px; }
        .receipt { max-width: 78mm; margin: 0 auto; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #333; margin: 8px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .bold { font-weight: bold; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="receipt">
        {{-- Identitas Unit Koperasi --}}
        <div class="center">
            <div class="bold">{{ strtoupper($koperasi->name) }}</div>
            <div>{{ $koperasi->address }}</div>
            @if ($koperasi->phone)
                <div>Telp: {{ $koperasi->phone }}</div>
            @endif
        </div>

        <div class="line"></div>

        {{-- Metadata Transaksi --}}
        <div class="row"><span>No:</span><span>{{ $sale->invoice_number }}</span></div>
        <div class="row">
            <span>Tgl:</span>
            <span>{{ optional($sale->created_at)?->setTimezone($tz)->format('d/m/Y H:i') }} WIB</span>
        </div>
        <div class="row"><span>Kasir:</span><span>{{ $sale->user?->name ?? '-' }}</span></div>
        <div class="row"><span>Status:</span><span class="bold">{{ strtoupper((string) $sale->status) }}</span></div>

        <div class="line"></div>

        {{-- Daftar Item Belanja --}}
        @foreach ($sale->items as $item)
            <div>{{ $item->product_name }}</div>
            <div class="row">
                <span>{{ (int) $item->quantity }} x Rp {{ number_format((int) $item->price_snapshot, 0, ',', '.') }}</span>
                <span>Rp {{ number_format((int) $item->subtotal, 0, ',', '.') }}</span>
            </div>
        @endforeach

        <div class="line"></div>

        {{-- Ringkasan Total & Pembayaran --}}
        <div class="row bold">
            <span>TOTAL</span>
            <span>Rp {{ number_format((int) $sale->total_amount, 0, ',', '.') }}</span>
        </div>
        <div class="row">
            <span>Metode</span>
            <span>{{ $sale->payment_method === 'qris' ? 'QRIS XENDIT' : 'TUNAI' }}</span>
        </div>

        @if ($sale->payment_method === 'cash')
            <div class="row">
                <span>Bayar</span>
                <span>Rp {{ number_format((int) $sale->amount_paid, 0, ',', '.') }}</span>
            </div>
            <div class="row">
                <span>Kembali</span>
                <span>Rp {{ number_format((int) $sale->change_amount, 0, ',', '.') }}</span>
            </div>
        @elseif ($payment)
            <div class="row">
                <span>Ref QRIS</span>
                <span>{{ $payment->payment_reference }}</span>
            </div>
        @endif

        <div class="line"></div>

        <div class="center">Terima kasih atas kunjungan Anda</div>
        <div class="center no-print" style="margin-top: 14px;">
            <button type="button" onclick="window.print()" style="padding: 8px 16px; cursor: pointer;">Cetak Struk</button>
        </div>
    </div>
</body>
</html>