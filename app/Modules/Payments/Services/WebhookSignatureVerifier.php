<?php

namespace App\Modules\Payments\Services;

use App\Models\Koperasi;

/**
 * ============================================================================
 * VERIFIKATOR CALLBACK TOKEN WEBHOOK XENDIT (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Memverifikasi keaslian permintaan webhook yang masuk dari server Xendit
 *   dengan membandingkan header `x-callback-token` terhadap Verification Token
 *   milik koperasi (atau default terpusat pada .env) secara constant-time (`hash_equals`)
 *   untuk mencegah timing attack.
 *
 * Korelasi:
 *   - Membaca token dari : App\Modules\Payments\Services\XenditCredentialResolver.
 *   - Dipakai oleh       : App\Modules\Payments\Services\PaymentWebhookService
 *                          dan App\Modules\Payments\Http\Controllers\XenditWebhookController.
 * ============================================================================
 */
final class WebhookSignatureVerifier
{
    /** Header resmi Xendit untuk autentikasi webhook callback. */
    public const HEADER_NAME = 'x-callback-token';

    public function __construct(
        private XenditCredentialResolver $credentials,
    ) {}

    /**
     * Membandingkan token dari header webhook Xendit terhadap token resmi terdaftar.
     */
    public function verify(?string $callbackToken, Koperasi $koperasi): bool
    {
        if ($callbackToken === null || trim($callbackToken) === '') {
            return false;
        }

        $expected = $this->credentials->webhookToken($koperasi);
        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, trim($callbackToken));
    }
}
