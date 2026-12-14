<?php

/**
 * ============================================================================
 * RUTE WEBHOOK PEMBAYARAN XENDIT (app/Modules/Payments/routes/web.php)
 * ============================================================================
 * Fungsi:
 *   Mendaftarkan endpoint penerima notifikasi pembayaran QRIS resmi dari Xendit
 *   (`POST /webhooks/xendit`) dengan pembatasan laju permintaan (rate limiter).
 *
 * Korelasi:
 *   - Dimuat otomatis oleh App\Modules\Payments\PaymentsServiceProvider.
 *   - Dikecualikan dari token CSRF pada bootstrap/app.php.
 *   - Ditangani oleh App\Modules\Payments\Http\Controllers\XenditWebhookController.
 * ============================================================================
 */

use App\Modules\Payments\Http\Controllers\XenditWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/xendit', XenditWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.xendit');
