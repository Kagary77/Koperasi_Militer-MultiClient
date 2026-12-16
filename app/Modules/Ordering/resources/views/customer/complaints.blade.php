{{--
============================================================================
HALAMAN PENGADUAN & LAYANAN PELANGGAN (Portal Pelanggan — UC-11)
============================================================================
Fungsi:
  Halaman pembungkus untuk merender komponen Livewire pengajuan dan riwayat
  pengaduan pelanggan beserta tanggapan resmi Admin Koperasi.

Korelasi:
  - Rute pemanggil : app/Modules/Ordering/routes/customer.php (`customer.complaints.index`)
  - Layout induk   : resources/views/components/layouts/customer.blade.php
  - Komponen anak  : app/Modules/Ordering/resources/views/livewire/⚡customer-complaints.blade.php
============================================================================
--}}

<x-layouts.customer title="Pengaduan Pelanggan">
    <livewire:ordering::customer-complaints
        :initial-order-number="$initialOrderNumber"
    />
</x-layouts.customer>