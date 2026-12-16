<?php

namespace Tests\Feature\Payments;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Ordering\Notifications\OrderStatusChangedNotification;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\WebhookSignatureVerifier;
use App\Modules\Payments\Services\XenditCredentialResolver;
use App\Modules\Pos\Services\CashierShiftService;
use App\Modules\Pos\Services\PosService;
use App\Modules\Pusat\Services\KoperasiManagementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN INTEGRASI XENDIT SANDBOX QRIS, WEBHOOK, & KEDALUWARSA 15 MENIT
 * ============================================================================
 * Fungsi:
 *   Memverifikasi seluruh kontrak integrasi Xendit QR Codes API (Tahap R5A)
 *   menggunakan `Http::fake()` agar pengujian deterministik tanpa koneksi internet:
 *   1. Resolusi 1 akun Xendit Sandbox terpusat (.env) vs override per koperasi.
 *   2. Pembuatan QRIS dinamis (`POST /qr_codes`) untuk POS & Order Online serta
 *      penggunaan ulang QRIS aktif (mencegah duplikasi tagihan).
 *   3. Keamanan webhook `POST /webhooks/xendit` (`x-callback-token`, cek nominal,
 *      idempotensi `provider_event_id`, pemotongan stok POS, & Email lunas online).
 *   4. Simulasi Xendit Sandbox resmi (`POST /qr_codes/{id}/payments/simulate`)
 *      dan larangan simulasi jika memakai kunci produksi (`xnd_production_*`).
 *   5. Pembatalan otomatis tagihan kedaluwarsa (`payments:expire-pending`) beserta
 *      pengembalian stok pesanan online.
 *
 * Korelasi:
 *   - Modul   : app/Modules/Payments/*, app/Console/Commands/ExpirePendingPaymentsCommand.php.
 *   - Tabel   : payments, payment_events, sales, orders, products, stock_mutations, audit_logs.
 * ============================================================================
 */
class XenditQrisAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Koperasi $koperasi;

    private User $admin;

    private User $kasir;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Konfigurasi Xendit Sandbox terpusat deterministik (independen dari .env lokal)
        config([
            'services.xendit.secret_key' => 'xnd_development_central_test_key',
            'services.xendit.webhook_token' => 'central_xendit_webhook_token_123',
            'services.xendit.base_url' => 'https://api.xendit.co',
            'services.xendit.api_version' => '2022-07-31',
            'services.xendit.qris_expiry_seconds' => 900,
        ]);

        $this->seed(DatabaseSeeder::class);
        $superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();

        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Xendit Test', 'address' => 'Jl. QRIS No. 1'],
            adminData: ['name' => 'Admin Xendit', 'email' => 'admin.xendit@koperasi.test', 'password' => 'Password123!'],
            actor: $superAdmin,
        );

        $this->koperasi = $created['koperasi'];
        $this->admin = $created['admin'];

        $this->kasir = new User;
        $this->kasir->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'name' => 'Kasir Xendit',
            'email' => 'kasir.xendit@koperasi.test',
            'email_verified_at' => now(),
            'password' => Hash::make('Password123!'),
            'role' => 'kasir',
            'is_active' => true,
        ])->save();

        $this->customer = new Customer;
        $this->customer->forceFill([
            'name' => 'Kopda Hendra',
            'email' => 'hendra@anggota.test',
            'email_verified_at' => now(),
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ])->save();

        $category = Category::query()->whereNull('koperasi_id')->firstOrFail();
        $unit = Unit::query()->firstOrFail();

        $this->product = new Product;
        $this->product->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'name' => 'Kopi Kapal Api 165g',
            'slug' => 'kopi-kapal-api-165g',
            'price' => 20000,
            'cost_price' => 16000,
            'stock' => 10,
            'is_available' => true,
        ])->save();
    }

    public function test_credential_resolver_uses_central_env_default_and_respects_koperasi_override(): void
    {
        $resolver = app(XenditCredentialResolver::class);

        // Tanpa override -> otomatis memakai 1 akun Xendit Sandbox terpusat dari config/services.php
        $this->assertSame('xnd_development_central_test_key', $resolver->secretKey($this->koperasi));
        $this->assertSame('central_xendit_webhook_token_123', $resolver->webhookToken($this->koperasi));
        $this->assertTrue($resolver->isSandbox($this->koperasi));

        // Jika diisi override pada koperasi -> override diprioritaskan
        $this->koperasi->forceFill([
            'gateway_credentials' => [
                'xendit_secret_key' => 'xnd_production_custom_kop',
                'xendit_webhook_token' => 'custom_token_kop',
            ],
        ])->save();

        $this->assertSame('xnd_production_custom_kop', $resolver->secretKey($this->koperasi->fresh()));
        $this->assertSame('custom_token_kop', $resolver->webhookToken($this->koperasi->fresh()));
        $this->assertFalse($resolver->isSandbox($this->koperasi->fresh()));
    }

    public function test_pos_qris_creation_and_idempotent_xendit_webhook_settlement(): void
    {
        Http::fake([
            'https://api.xendit.co/qr_codes' => Http::response([
                'id' => 'qr_sandbox_pos_001',
                'reference_id' => 'QR-IGNORED-BY-ASSERT',
                'qr_string' => '00020101021226660014ID.CO.XENDIT.WWW0118936000000000000000520454995802ID5912KOPERASI6304ABCD',
                'expires_at' => now('UTC')->addMinutes(15)->toIso8601String(),
            ], 201),
        ]);

        // 1. Buka shift & checkout POS metode QRIS (status awal 'open', stok belum dipotong)
        app(CashierShiftService::class)->open($this->koperasi, $this->kasir, 50000);
        $sale = app(PosService::class)->checkout(
            koperasi: $this->koperasi,
            cashier: $this->kasir,
            items: [$this->product->id => 3],
            paymentMethod: 'qris',
        );

        $this->assertSame('open', $sale->status);
        $this->assertSame(10, (int) $this->product->fresh()->stock);

        // 2. Bangkitkan QRIS Xendit (pemanggilan kedua harus mengembalikan tagihan aktif yang sama)
        $paymentService = app(PaymentService::class);
        $payment = $paymentService->initiateForSale($sale);
        $reused = $paymentService->initiateForSale($sale);

        $this->assertSame($payment->id, $reused->id);
        $this->assertSame('xendit', $payment->provider);
        $this->assertSame('qr_sandbox_pos_001', $payment->provider_payment_id);
        $this->assertSame(60000, (int) $payment->amount);

        // Pastikan Xendit hanya dipanggil 1 kali dengan header api-version & Basic Auth
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpClientRequest $req): bool => $req->url() === 'https://api.xendit.co/qr_codes'
            && $req->hasHeader('api-version', '2022-07-31')
            && $req->hasHeader('Idempotency-key', $payment->payment_reference)
            && $req['amount'] === 60000);

        $webhookPayload = [
            'event' => 'qr.payment',
            'data' => [
                'id' => 'qrpy_evt_pos_001',
                'qr_id' => $payment->provider_payment_id,
                'reference_id' => $payment->payment_reference,
                'amount' => 60000,
                'status' => 'SUCCEEDED',
            ],
        ];

        // 3. Token callback salah wajib ditolak HTTP 401
        $this->postJson(route('webhooks.xendit'), $webhookPayload, [
            WebhookSignatureVerifier::HEADER_NAME => 'token-palsu',
        ])->assertUnauthorized();

        // 4. Nominal tidak cocok wajib ditolak HTTP 422
        $mismatchPayload = $webhookPayload;
        $mismatchPayload['data']['id'] = 'qrpy_evt_pos_mismatch';
        $mismatchPayload['data']['amount'] = 1000;
        $this->postJson(route('webhooks.xendit'), $mismatchPayload, [
            WebhookSignatureVerifier::HEADER_NAME => 'central_xendit_webhook_token_123',
        ])->assertStatus(422);

        // 5. Webhook sah pertama -> melunasi sale & memotong stok 10 -> 7
        $this->postJson(route('webhooks.xendit'), $webhookPayload, [
            WebhookSignatureVerifier::HEADER_NAME => 'central_xendit_webhook_token_123',
        ])->assertOk()->assertJsonPath('code', 'settled');

        $this->assertSame('settled', $payment->fresh()->status);
        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame(7, (int) $this->product->fresh()->stock);

        // 6. Webhook duplikat (retry Xendit) -> diabaikan idempoten, stok tetap 7
        $this->postJson(route('webhooks.xendit'), $webhookPayload, [
            WebhookSignatureVerifier::HEADER_NAME => 'central_xendit_webhook_token_123',
        ])->assertOk()->assertJsonPath('code', 'duplicate_ignored');

        $this->assertSame(7, (int) $this->product->fresh()->stock);
        $this->assertSame(1, PaymentEvent::query()->where('provider_event_id', 'qrpy_evt_pos_001')->count());
    }

    public function test_online_order_xendit_webhook_settles_order_and_sends_email_notification(): void
    {
        Notification::fake();

        Http::fake([
            'https://api.xendit.co/qr_codes' => Http::response([
                'id' => 'qr_sandbox_ord_001',
                'qr_string' => '000201010212XENDITORDERQRSTRING6304EFGH',
                'expires_at' => now('UTC')->addMinutes(15)->toIso8601String(),
            ], 201),
        ]);

        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'customer_id' => $this->customer->id,
            'order_number' => 'ORD-XND-001',
            'status' => 'pending_payment',
            'total_amount' => 40000,
        ])->save();

        $payment = app(PaymentService::class)->initiateForOrder($order);

        $this->postJson(route('webhooks.xendit'), [
            'event' => 'qr.payment',
            'data' => [
                'id' => 'qrpy_evt_ord_001',
                'qr_id' => $payment->provider_payment_id,
                'reference_id' => $payment->payment_reference,
                'amount' => 40000,
                'status' => 'SUCCEEDED',
            ],
        ], [
            WebhookSignatureVerifier::HEADER_NAME => 'central_xendit_webhook_token_123',
        ])->assertOk()->assertJsonPath('code', 'settled');

        $this->assertSame('paid', $order->fresh()->status);

        // Konfirmasi pelunasan pesanan online terkirim melalui Email + Database
        Notification::assertSentTo(
            $this->customer,
            OrderStatusChangedNotification::class,
            fn (OrderStatusChangedNotification $n, array $channels): bool => $n->status === 'paid'
                && in_array('mail', $channels, true)
                && in_array('database', $channels, true),
        );
    }

    public function test_sandbox_simulation_settles_idempotently_and_is_blocked_for_production_keys(): void
    {
        Http::fake([
            'https://api.xendit.co/qr_codes' => Http::response([
                'id' => 'qr_sandbox_sim_001',
                'qr_string' => '000201010212XENDITSIMQR63041234',
                'expires_at' => now('UTC')->addMinutes(15)->toIso8601String(),
            ], 201),
            'https://api.xendit.co/qr_codes/qr_sandbox_sim_001/payments/simulate' => Http::response([
                'id' => 'qrpy_sim_001',
                'qr_id' => 'qr_sandbox_sim_001',
                'status' => 'SUCCEEDED',
                'amount' => 20000,
            ], 200),
        ]);

        app(CashierShiftService::class)->open($this->koperasi, $this->kasir, 50000);
        $sale = app(PosService::class)->checkout(
            koperasi: $this->koperasi,
            cashier: $this->kasir,
            items: [$this->product->id => 1],
            paymentMethod: 'qris',
        );

        $paymentService = app(PaymentService::class);
        $payment = $paymentService->initiateForSale($sale);

        // Simulasi resmi Xendit Sandbox melunasi pembayaran dan memotong stok 10 -> 9
        $settled = $paymentService->simulateSandboxPayment($payment);
        $this->assertTrue($settled->isSettled());
        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame(9, (int) $this->product->fresh()->stock);

        // Jika webhook Xendit dengan ID yang sama menyusul masuk, tetap aman (tidak potong stok 2x)
        $this->postJson(route('webhooks.xendit'), [
            'event' => 'qr.payment',
            'data' => [
                'id' => 'qrpy_sim_001',
                'qr_id' => 'qr_sandbox_sim_001',
                'reference_id' => $payment->payment_reference,
                'amount' => 20000,
                'status' => 'SUCCEEDED',
            ],
        ], [
            WebhookSignatureVerifier::HEADER_NAME => 'central_xendit_webhook_token_123',
        ])->assertOk()->assertJsonPath('code', 'duplicate_ignored');

        $this->assertSame(9, (int) $this->product->fresh()->stock);

        // Kunci produksi tidak boleh menjalankan simulasi sandbox
        config(['services.xendit.secret_key' => 'xnd_production_live_key']);
        $otherPayment = new Payment;
        $otherPayment->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'sale_id' => $sale->id,
            'provider' => 'xendit',
            'payment_reference' => 'QR-PROD-BLOCK-01',
            'provider_payment_id' => 'qr_prod_001',
            'amount' => 20000,
            'status' => 'pending',
            'expired_at' => now()->addMinutes(15),
        ])->save();

        $this->expectException(PaymentException::class);
        $paymentService->simulateSandboxPayment($otherPayment);
    }

    public function test_expire_pending_command_cancels_overdue_order_and_restores_stock(): void
    {
        // Buat order online yang sudah menahan 4 unit stok (stok awal 10 -> 6)
        $this->product->forceFill(['stock' => 6])->save();

        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'customer_id' => $this->customer->id,
            'order_number' => 'ORD-EXPIRE-001',
            'status' => 'pending_payment',
            'total_amount' => 80000,
        ])->save();

        $item = new OrderItem;
        $item->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'price_snapshot' => 20000,
            'quantity' => 4,
            'subtotal' => 80000,
        ])->save();

        $payment = new Payment;
        $payment->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'order_id' => $order->id,
            'provider' => 'xendit',
            'payment_reference' => 'QR-OVERDUE-001',
            'provider_payment_id' => 'qr_overdue_001',
            'amount' => 80000,
            'status' => 'pending',
            'expired_at' => now()->subMinute(), // sudah melewati batas 15 menit
        ])->save();

        $this->artisan('payments:expire-pending')->assertSuccessful();

        $this->assertSame('expired', $payment->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(10, (int) $this->product->fresh()->stock); // stok pulih penuh 6 + 4 = 10
    }
}
