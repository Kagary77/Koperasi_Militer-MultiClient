{{--
============================================================================
HALAMAN KONFIRMASI CHECKOUT PELANGGAN (Portal Pelanggan — UC-06 & UC-07)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire konfirmasi pesanan
  sebelum pembuatan tagihan QRIS Xendit.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/customer.php (`customer.checkout.show`)
  - Layout induk   : resources/views/components/layouts/customer.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡checkout-view.blade.php
============================================================================
--}}

<x-layouts.customer :title="'Checkout — ' . $koperasi->name">
    <livewire:ordering::checkout-view
        :koperasi-id="$koperasi->id"
        :koperasi-slug="$koperasi->slug"
    />
</x-layouts.customer>