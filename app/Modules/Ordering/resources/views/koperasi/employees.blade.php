{{--
============================================================================
HALAMAN MANAJEMEN KARYAWAN KOPERASI (Portal Koperasi — UC-22)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire pengelolaan akun
  Admin Koperasi dan Kasir pada tenant koperasi aktif.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/koperasi.php (`koperasi.employees.index`)
  - Otorisasi      : Middleware `role:admin_koperasi` + `koperasi`
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡employee-manager.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="Manajemen Karyawan">
    <livewire:ordering::employee-manager :koperasi-id="$koperasi->id" />
</x-layouts.koperasi>