{{--
============================================================================
HALAMAN PERSETUJUAN VOID & PENCATATAN REFUND POS (Portal Koperasi — UC-14)
============================================================================
Fungsi:
  Halaman pembungkus khusus Admin Koperasi untuk meninjau pengajuan void
  dari kasir (`void_requested`) dan mencatat penyelesaian SOP Refund Luar
  Sistem (`voided -> refunded`).

Korelasi:
  - Rute pemanggil : app/Modules/Pos/routes/koperasi.php (`koperasi.pos.voids`)
  - Otorisasi      : Middleware `role:admin_koperasi` + `koperasi`
  - Layout induk   : resources/views/components/layouts/koperasi.blade.php
  - Komponen anak  : app/Modules/Pos/resources/views/livewire/⚡void-approvals.blade.php
============================================================================
--}}

<x-layouts.koperasi :koperasi="$koperasi" title="Persetujuan Void POS">
    <livewire:pos::void-approvals :koperasi-id="$koperasi->id" />
</x-layouts.koperasi>