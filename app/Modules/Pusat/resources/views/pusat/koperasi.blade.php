{{--
============================================================================
HALAMAN MANAJEMEN UNIT KOPERASI (Portal Pusat)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire manajemen tenant koperasi.

Korelasi:
  - Rute pemanggil : routes/pusat.php -> name('pusat.koperasi.index')
  - Layout induk   : resources/views/components/layouts/pusat.blade.php
  - Komponen anak  : app/Modules/Pusat/resources/views/livewire/⚡koperasi-manager.blade.php
============================================================================
--}}
<x-layouts.pusat title="Manajemen Unit Koperasi">
    <livewire:pusat::koperasi-manager />
</x-layouts.pusat>