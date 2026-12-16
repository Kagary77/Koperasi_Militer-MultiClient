<?php

/**
 * ============================================================================
 * RUTE OPERASIONAL POS, STRUK THERMAL, & PERSETUJUAN VOID (Modul Pos)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan 3 rute utama operasional kasir pada Portal Koperasi:
 *   1. `GET /pos`                 (`koperasi.pos.index`)   -> Terminal POS & Shift Kasir (Admin & Kasir).
 *   2. `GET /pos/receipt/{sale}`  (`koperasi.pos.receipt`) -> Halaman Cetak Struk Thermal 80mm.
 *   3. `GET /pos/voids`           (`koperasi.pos.voids`)   -> Persetujuan Void & Pencatatan Refund (khusus Admin).
 *
 * Korelasi:
 *   - Dimuat langsung oleh `PosServiceProvider` (via `loadRoutesFrom`).
 *   - Dibungkus `PortalRoutes::koperasi()` (middleware `web`, `auth:web`, `mfa`, `koperasi`).
 *   - Rute struk memverifikasi ulang `$sale->koperasi_id === $koperasi->id` sebagai
 *     pertahanan berlapis (defense-in-depth) terhadap akses struk lintas koperasi.
 * ============================================================================
 */

use App\Models\Koperasi;
use App\Models\Payment;
use App\Models\Sale;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::koperasi(function (): void {
    // 1. Terminal POS & Manajemen Shift Kasir (Admin Koperasi & Kasir)
    Route::get('/pos', fn (Koperasi $koperasi) => view('pos::koperasi.terminal', ['koperasi' => $koperasi]))
        ->name('pos.index');

    // 2. Cetak Struk Thermal Transaksi POS (terisolasi ketat per koperasi)
    Route::get('/pos/receipt/{sale}', function (Koperasi $koperasi, Sale $sale) {
        abort_unless((int) $sale->koperasi_id === (int) $koperasi->id, 404);

        $sale->load(['items', 'user:id,name']);

        // Ambil referensi QRIS Xendit terbaru bila transaksi dibayar menggunakan QRIS
        $payment = $sale->payment_method === 'qris'
            ? Payment::query()
                ->withoutGlobalScope('koperasi')
                ->where('koperasi_id', $koperasi->id)
                ->where('sale_id', $sale->id)
                ->latest('id')
                ->first()
            : null;

        return view('pos::koperasi.receipt', [
            'koperasi' => $koperasi,
            'sale' => $sale,
            'payment' => $payment,
        ]);
    })->name('pos.receipt');

    // 3. Panel Persetujuan Void & Pencatatan SOP Refund Luar Sistem (khusus Admin Koperasi)
    Route::middleware('role:admin_koperasi')->group(function (): void {
        Route::get('/pos/voids', fn (Koperasi $koperasi) => view('pos::koperasi.void-approvals', ['koperasi' => $koperasi]))
            ->name('pos.voids');
    });
});
