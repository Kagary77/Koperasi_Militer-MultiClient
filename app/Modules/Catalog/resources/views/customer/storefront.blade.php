{{--
============================================================================
HALAMAN ETALASE KATALOG UNIT KOPERASI (Portal Pelanggan — UC-03)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire etalase produk
  pada unit koperasi terpilih menggunakan layout Portal Pelanggan.

Korelasi:
  - Rute pemanggil : app/Modules/Catalog/routes/customer.php (`customer.catalog.show`)
  - Layout induk   : resources/views/components/layouts/customer.blade.php
  - Komponen anak  : app/Modules/Catalog/resources/views/livewire/⚡storefront.blade.php
============================================================================
--}}

<x-layouts.customer :title="'Katalog — ' . $koperasi->name">
    <livewire:catalog::storefront
        :koperasi-id="$koperasi->id"
        :koperasi-slug="$koperasi->slug"
    />
</x-layouts.customer>