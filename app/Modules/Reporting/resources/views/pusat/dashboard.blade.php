{{--
============================================================================
HALAMAN DASHBOARD NASIONAL PUSAT (Portal Pusat — SIKOPMAS)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire Dashboard Nasional
  menggunakan layout Portal Pusat.

Korelasi:
  - Rute pemanggil : `routes/pusat.php` (`pusat.dashboard`)
  - Layout induk   : `resources/views/components/layouts/pusat.blade.php`
  - Komponen anak  : `app/Modules/Reporting/resources/views/livewire/⚡pusat-dashboard.blade.php`
============================================================================
--}}

<x-layouts.pusat title="Dashboard Nasional">
    <livewire:reporting::pusat-dashboard />
</x-layouts.pusat>