{{--
============================================================================
HALAMAN DETAIL PESANAN & PEMBAYARAN QRIS XENDIT (Portal Pelanggan)
============================================================================
Fungsi:
  Halaman pembungkus untuk menampilkan pelacakan status pesanan, panel QRIS
  Xendit dinamis, rincian item, dan informasi pengambilan di loket koperasi.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/customer.php (`customer.orders.show`)
  - Layout induk   : resources/views/components/layouts/customer.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡customer-order-detail.blade.php
============================================================================
--}}

<x-layouts.customer :title="'Pesanan ' . $order->order_number">
    <livewire:ordering::customer-order-detail
        :order-id="$order->id"
    />
</x-layouts.customer>