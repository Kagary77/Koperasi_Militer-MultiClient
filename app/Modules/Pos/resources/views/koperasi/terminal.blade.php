{{--
============================================================================
HALAMAN TERMINAL POS & SHIFT KASIR (Portal Koperasi — UC-14)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire Terminal POS layar
  sentuh (buka/tutup shift, scan barcode, pembayaran Tunai & QRIS Xendit,
  cetak struk, dan pengajuan void).

Korelasi:
  - Rute pemanggil : app/Modules/Pos/routes/koperasi.php (`koperasi.pos.index`)
  - Otorisasi      : Admin Koperasi & Kasir pada unit koperasi aktif
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Pos/resources/views/livewire/⚡terminal.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="POS &amp; Shift Kasir">
    <livewire:pos::terminal :koperasi-id="$koperasi->id" :koperasi-slug="$koperasi->slug" />
</x-layouts.koperasi>