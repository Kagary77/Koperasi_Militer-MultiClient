{{--
============================================================================
HALAMAN RIWAYAT PESANAN SAYA (Portal Pelanggan — UC-10)
============================================================================
Fungsi:
  Halaman pembungkus untuk menampilkan daftar seluruh pesanan online milik
  pelanggan beserta filter status.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/customer.php (`customer.orders.index`)
  - Layout induk   : resources/views/components/layouts/customer.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡customer-orders.blade.php
============================================================================
--}}

<x-layouts.customer title="Pesanan Saya">
    <livewire:ordering::customer-orders />
</x-layouts.customer>