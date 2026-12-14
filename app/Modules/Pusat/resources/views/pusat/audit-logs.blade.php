{{--
============================================================================
HALAMAN JEJAK AUDIT LINTAS TENANT (Portal Pusat)
============================================================================
Fungsi:
  Halaman pembungkus untuk menampilkan log audit read-only dari seluruh
  unit koperasi, sistem scheduler, dan webhook pembayaran Xendit.

Korelasi:
  - Rute pemanggil : routes/pusat.php -> name('pusat.audit-logs.index')
  - Layout induk   : resources/views/components/layouts/pusat.blade.php
  - Komponen anak  : app/Modules/Pusat/resources/views/livewire/⚡audit-log-viewer.blade.php
============================================================================
--}}
<x-layouts.pusat title="Audit Log Lintas Tenant">
    <livewire:pusat::audit-log-viewer />
</x-layouts.pusat>