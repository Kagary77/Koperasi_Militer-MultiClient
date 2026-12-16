{{--
============================================================================
HALAMAN LAPORAN KONSOLIDASI NASIONAL (Portal Pusat)
============================================================================
Fungsi:
  Halaman pembungkus untuk rekapitulasi performa lintas unit koperasi dan
  unduhan CSV konsolidasi nasional.

Korelasi:
  - Rute pemanggil : routes/pusat.php -> name('pusat.reports.index')
  - Layout induk   : resources/views/components/layouts/pusat.blade.php
  - Komponen anak  : app/Modules/Pusat/resources/views/livewire/⚡national-report-viewer.blade.php
============================================================================
--}}
<x-layouts.pusat title="Laporan Konsolidasi Nasional">
    <livewire:pusat::national-report-viewer />
</x-layouts.pusat>