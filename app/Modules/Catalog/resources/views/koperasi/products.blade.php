{{--
============================================================================
HALAMAN PRODUK & STOK KOPERASI (Portal Koperasi — UC-12 & UC-13)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire pengelolaan katalog
  produk, kategori tambahan koperasi, penyesuaian stok, dan sakelar habis.

Korelasi:
  - Rute pemanggil : app/Modules/Catalog/routes/koperasi.php (`koperasi.products.index`)
  - Otorisasi      : Admin Koperasi (akses penuh) & Kasir (lihat katalog + sakelar UC-13)
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Catalog/resources/views/livewire/⚡product-manager.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="Produk & Stok">
    <livewire:catalog::product-manager :koperasi-id="$koperasi->id" />
</x-layouts.koperasi>