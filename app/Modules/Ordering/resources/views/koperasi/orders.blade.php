{{--
============================================================================
HALAMAN PESANAN ONLINE KOPERASI (Portal Koperasi — UC-15)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire pengelolaan antrean
  pesanan online milik pelanggan pada tenant koperasi aktif.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/koperasi.php (`koperasi.orders.index`)
  - Otorisasi      : Admin Koperasi (proses + batal) & Kasir (proses status)
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡order-manager.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="Pesanan Online">
    <livewire:ordering::order-manager :koperasi-id="$koperasi->id" />
</x-layouts.koperasi>