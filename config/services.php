<?php

/**
 * ============================================================================
 * KONFIGURASI LAYANAN PIHAK KETIGA (config/services.php)
 * ============================================================================
 * Fungsi:
 *   Menyimpan konfigurasi layanan eksternal aplikasi (email provider pihak
 *   ketiga dan Xendit Payment Gateway terpusat sebagai default seluruh koperasi).
 *
 * Korelasi:
 *   - Seluruh dependensi WhatsApp & Fake QRIS telah dihapus pada Refactor v2.
 *   - Blok `xendit` dibaca oleh `App\Modules\Payments\Gateways\XenditQrisGateway`
 *     dan `App\Modules\Payments\Services\WebhookSignatureVerifier` (Tahap R5).
 *   - Kredensial default di sini dapat di-override per koperasi secara opsional
 *     melalui `koperasis.gateway_credentials` (dikelola Portal Pusat).
 * ============================================================================
 */

return [

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ------------------------------------------------------------------------
    // Xendit Sandbox / Production Terpusat (Default Payment Gateway QRIS)
    // ------------------------------------------------------------------------
    'xendit' => [
        'secret_key' => env('XENDIT_SECRET_KEY', ''),
        'webhook_token' => env('XENDIT_WEBHOOK_TOKEN', ''),
        'base_url' => rtrim((string) env('XENDIT_BASE_URL', 'https://api.xendit.co'), '/'),
        'api_version' => env('XENDIT_API_VERSION', '2022-07-31'),
        'qris_expiry_seconds' => (int) env('XENDIT_QRIS_EXPIRY_SECONDS', 900), // default 15 menit
    ],

];
