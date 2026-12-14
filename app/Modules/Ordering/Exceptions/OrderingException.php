<?php

namespace App\Modules\Ordering\Exceptions;

use RuntimeException;

/**
 * ============================================================================
 * EXCEPTION DOMAIN PEMESANAN & PENGADUAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Menyediakan pesan kesalahan bisnis berbahasa Indonesia yang terstruktur
 *   dan aman ditampilkan langsung ke antarmuka Koperasi maupun Pelanggan.
 *
 * Korelasi:
 *   - Dilempar oleh : KoperasiOrderService, ComplaintService, CustomerCartService,
 *                     CustomerCheckoutService (Tahap P3), CustomerComplaintService (Tahap P4).
 *   - Ditangkap oleh: Komponen Livewire modul Ordering & Catalog.
 * ============================================================================
 */
final class OrderingException extends RuntimeException
{
    public static function unauthorizedAction(string $message): self
    {
        return new self($message);
    }

    public static function invalidOrderTransition(string $current, string $target): self
    {
        return new self("Perubahan status pesanan dari '{$current}' ke '{$target}' tidak diizinkan.");
    }

    public static function orderCannotBeCancelled(string $current): self
    {
        return new self("Pesanan berstatus '{$current}' tidak dapat dibatalkan oleh Admin Koperasi.");
    }

    public static function cancellationReasonRequired(): self
    {
        return new self('Alasan pembatalan pesanan wajib diisi.');
    }

    public static function invalidComplaintStatus(string $status): self
    {
        return new self("Status pengaduan '{$status}' tidak valid.");
    }

    public static function complaintAlreadyClosed(): self
    {
        return new self('Pengaduan yang sudah selesai atau ditolak tidak dapat diubah lagi.');
    }

    public static function adminResponseRequired(): self
    {
        return new self('Tanggapan Admin Koperasi wajib diisi.');
    }

    // ------------------------------------------------------------------------
    // Exception Khusus Keranjang & Checkout Pelanggan (Tahap P2–P3)
    // ------------------------------------------------------------------------

    public static function koperasiInactive(): self
    {
        return new self('Unit koperasi ini sedang tidak beroperasi sehingga transaksi sementara ditutup.');
    }

    public static function productNotAvailable(string $productName): self
    {
        return new self("Produk \"{$productName}\" sedang tidak tersedia atau sudah dihapus dari katalog.");
    }

    public static function insufficientStock(string $productName, int $availableStock): self
    {
        return new self("Stok produk \"{$productName}\" tidak mencukupi (tersisa {$availableStock}).");
    }

    public static function invalidQuantity(): self
    {
        return new self('Jumlah pembelian produk minimal 1 unit.');
    }

    public static function cartEmpty(): self
    {
        return new self('Keranjang belanja Anda pada unit koperasi ini masih kosong.');
    }

    public static function minimumOrderNotMet(int $minAmount): self
    {
        $formatted = number_format($minAmount, 0, ',', '.');

        return new self("Minimum subtotal belanja nasional adalah Rp {$formatted}. Silakan tambahkan item lagi.");
    }
}
