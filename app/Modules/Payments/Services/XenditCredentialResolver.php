<?php

namespace App\Modules\Payments\Services;

use App\Models\Koperasi;

/**
 * ============================================================================
 * RESOLVER KREDENSIAL XENDIT (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Menentukan Secret API Key dan Webhook Callback Token Xendit yang berlaku
 *   untuk sebuah unit koperasi secara terpusat:
 *   1. Prioritas pertama : Override khusus pada `koperasis.gateway_credentials`
 *      (terenkripsi) apabila Super Admin mengisi akun Xendit mandiri bagi unit tersebut.
 *   2. Fallback default  : 1 akun Xendit Sandbox terpusat dari `.env` melalui
 *      `config('services.xendit.secret_key')` & `config('services.xendit.webhook_token')`.
 *
 * Korelasi:
 *   - Membaca data : App\Models\Koperasi (`gateway_credentials`) & config/services.php.
 *   - Dipakai oleh : PaymentService (saat membuat/cek QRIS) dan
 *                    WebhookSignatureVerifier (saat memverifikasi x-callback-token).
 * ============================================================================
 */
final class XenditCredentialResolver
{
    /**
     * Mengembalikan Xendit Secret API Key untuk koperasi terkait (override -> default .env).
     */
    public function secretKey(?Koperasi $koperasi = null): string
    {
        $override = $this->readOverride($koperasi, 'xendit_secret_key');
        if ($override !== '') {
            return $override;
        }

        return trim((string) config('services.xendit.secret_key', ''));
    }

    /**
     * Mengembalikan Xendit Webhook Verification Token untuk koperasi terkait (override -> default .env).
     */
    public function webhookToken(?Koperasi $koperasi = null): string
    {
        $override = $this->readOverride($koperasi, 'xendit_webhook_token');
        if ($override !== '') {
            return $override;
        }

        return trim((string) config('services.xendit.webhook_token', ''));
    }

    /**
     * Memeriksa apakah koperasi ini sedang berjalan pada mode Xendit Sandbox (kunci xnd_development_*).
     */
    public function isSandbox(?Koperasi $koperasi = null): bool
    {
        return str_starts_with($this->secretKey($koperasi), 'xnd_development_');
    }

    /**
     * Membaca kunci spesifik dari array terenkripsi `gateway_credentials` milik koperasi.
     */
    private function readOverride(?Koperasi $koperasi, string $key): string
    {
        if (! $koperasi instanceof Koperasi) {
            return '';
        }

        $credentials = $koperasi->gateway_credentials;
        if (! is_array($credentials)) {
            return '';
        }

        return trim((string) ($credentials[$key] ?? ''));
    }
}
