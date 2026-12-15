<?php

namespace App\Modules\Pos;

use App\Modules\ModuleServiceProvider;

/**
 * ============================================================================
 * SERVICE PROVIDER MODUL POS (app/Modules/Pos/PosServiceProvider.php)
 * ============================================================================
 * Fungsi:
 *   Menghubungkan modul Point of Sale (shift kasir, terminal kasir Tunai/QRIS,
 *   cetak struk thermal, dan persetujuan void) ke siklus hidup aplikasi melalui
 *   `ModuleServiceProvider`.
 *
 * Korelasi:
 *   - Didaftarkan pada `bootstrap/providers.php`.
 *   - Alias `'pos'` otomatis mendaftarkan:
 *       1. Blade views pada `app/Modules/Pos/resources/views` (`pos::...`).
 *       2. Komponen Livewire 4 pada `.../resources/views/livewire`:
 *          - `pos::terminal`       (Terminal POS & Shift Kasir — UC-14).
 *          - `pos::void-approvals` (Persetujuan Void & SOP Refund — khusus Admin).
 *       3. Berkas rute `routes/koperasi.php`.
 * ============================================================================
 */
final class PosServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Layanan domain POS (CashierShiftService, PosService, PosVoidService)
        // di-resolve otomatis oleh Service Container Laravel.
    }

    protected function moduleAlias(): string
    {
        return 'pos';
    }
}
