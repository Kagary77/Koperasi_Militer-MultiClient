<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * ============================================================================
 * EXCEPTION DOMAIN PEMBAYARAN (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Menyediakan pesan kesalahan operasional berbahasa Indonesia yang aman
 *   ditampilkan langsung ke kasir POS maupun pelanggan saat terjadi kendala
 *   validasi atau konfigurasi pembayaran Xendit.
 *
 * Korelasi:
 *   - Dilempar oleh : PaymentService, XenditQrisGateway.
 *   - Ditangkap oleh: Komponen Livewire `pos::terminal` & alur Checkout Pelanggan.
 * ============================================================================
 */
final class PaymentException extends RuntimeException
{
    public static function orderNotPayable(): self
    {
        return new self('Pesanan tidak dalam status menunggu pembayaran.');
    }

    public static function saleNotPayable(): self
    {
        return new self('Transaksi POS tidak dalam status terbuka untuk pembayaran QRIS.');
    }

    public static function gatewayNotConfigured(): self
    {
        return new self('Kunci API Xendit belum dikonfigurasi. Lengkapi XENDIT_SECRET_KEY pada .env atau pengaturan koperasi.');
    }

    public static function gatewayUnavailable(): self
    {
        return new self('Layanan pembayaran Xendit sedang mengalami gangguan jaringan. Silakan coba beberapa saat lagi.');
    }

    public static function gatewayRejected(string $detail = ''): self
    {
        $suffix = $detail !== '' ? " ({$detail})" : '';

        return new self("Permintaan pembuatan QRIS ditolak oleh Xendit{$suffix}.");
    }

    public static function sandboxSimulationNotAllowed(): self
    {
        return new self('Simulasi pembayaran hanya dapat dijalankan menggunakan kunci Xendit Sandbox (xnd_development_).');
    }
}
