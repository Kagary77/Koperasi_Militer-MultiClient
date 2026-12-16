<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Services\PaymentWebhookService;
use App\Modules\Payments\Services\WebhookSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ============================================================================
 * CONTROLLER PENERIMA WEBHOOK XENDIT (Modul Payments)
 * ============================================================================
 * Fungsi:
 *   Menerima permintaan HTTP POST JSON dari server Xendit pada `/webhooks/xendit`,
 *   membaca header `x-callback-token`, lalu mendelegasikan seluruh pemrosesan
 *   verifikasi & pelunasan ke PaymentWebhookService.
 *
 * Korelasi:
 *   - Rute     : app/Modules/Payments/routes/web.php (`webhooks.xendit`).
 *   - CSRF     : Dikecualikan di bootstrap/app.php.
 *   - Layanan  : App\Modules\Payments\Services\PaymentWebhookService.
 * ============================================================================
 */
final class XenditWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentWebhookService $service): JsonResponse
    {
        $decoded = json_decode($request->getContent(), true);

        if (! is_array($decoded)) {
            return response()->json([
                'code' => 'invalid_json',
                'message' => 'Body webhook Xendit harus berupa JSON yang valid.',
            ], 422);
        }

        $callbackToken = $request->header(WebhookSignatureVerifier::HEADER_NAME);
        $result = $service->handleXenditWebhook($callbackToken, $decoded);

        return response()->json([
            'code' => $result['code'],
            'message' => $result['message'],
        ], $result['http_status']);
    }
}
