{{--
============================================================================
HALAMAN LAPORAN PENJUALAN KOPERASI (Portal Koperasi — UC-16)
============================================================================
Fungsi:
  Halaman pembungkus khusus Admin Koperasi untuk merender laporan penjualan
  interaktif beserta filter periode WIB, kanal, dan pintasan ekspor CSV/PDF.

Korelasi:
  - Rute pemanggil : app/Modules/Reporting/routes/koperasi.php (`koperasi.reports.index`)
  - Otorisasi      : Middleware `role:admin_koperasi` + `koperasi`
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Reporting/resources/views/livewire/⚡sales-report.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="Laporan Penjualan">
    <livewire:reporting::sales-report :koperasi-id="$koperasi->id" :koperasi-slug="$koperasi->slug" />
</x-layouts.koperasi>