{{--
============================================================================
HALAMAN KERANJANG BELANJA PELANGGAN (Portal Pelanggan — UC-05)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire keranjang belanja
  pelanggan pada unit koperasi tertentu.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/customer.php (`customer.cart.show`)
  - Middleware     : `customer.auth`, `customer.verified`
  - Layout induk   : resources/views/components/layouts/customer.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡cart-view.blade.php
============================================================================
--}}

<x-layouts.customer :title="'Keranjang — ' . $koperasi->name">
    <livewire:ordering::cart-view
        :koperasi-id="$koperasi->id"
        :koperasi-slug="$koperasi->slug"
    />
</x-layouts.customer>