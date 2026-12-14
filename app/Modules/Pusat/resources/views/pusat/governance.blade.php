{{--
============================================================================
HALAMAN TATA KELOLA & TARIF NASIONAL (Portal Pusat)
============================================================================
Fungsi:
  Halaman pembungkus terpadu untuk mengatur Tarif Nasional (PPN, biaya layanan,
  batas minimum) sekaligus Master Kategori Global dalam satu tempat.

Korelasi:
  - Rute pemanggil : routes/pusat.php -> name('pusat.governance.index')
  - Layout induk   : resources/views/components/layouts/pusat.blade.php
  - Komponen anak  : app/Modules/Pusat/resources/views/livewire/⚡global-settings-manager.blade.php
============================================================================
--}}
<x-layouts.pusat title="Tata Kelola & Tarif Nasional">
    <livewire:pusat::global-settings-manager />
</x-layouts.pusat>