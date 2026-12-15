{{--
============================================================================
HALAMAN PENGADUAN PELANGGAN KOPERASI (Portal Koperasi — UC-17)
============================================================================
Fungsi:
  Halaman pembungkus khusus Admin Koperasi untuk meninjau dan menanggapi
  tiket pengaduan pelanggan pada unit koperasi aktif.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/koperasi.php (`koperasi.complaints.index`)
  - Otorisasi      : Middleware `role:admin_koperasi` + `koperasi`
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡complaint-manager.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="Pengaduan Pelanggan">
    <livewire:ordering::complaint-manager :koperasi-id="$koperasi->id" />
</x-layouts.koperasi>