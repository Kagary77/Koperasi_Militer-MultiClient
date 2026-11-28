<?php

namespace Tests\Feature\Pelanggan;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Modules\Payments\Services\PaymentWebhookService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutAndQrisTest extends TestCase
{
    use RefreshDatabase;

    private Koperasi $kopA;

    private Customer $customer;

    private Product $productA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->kopA = Koperasi::query()->where('slug', 'primkopad-yonif-501')->firstOrFail();
        $this->customer = Customer::query()->where('email', 'budi@anggota.test')->firstOrFail();

        $this->productA = Product::query()->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $this->kopA->id)
            ->where('is_available', true)
            ->where('stock', '>=', 5)
            ->orderBy('id')
            ->firstOrFail();
    }

    public function test_atomic_checkout_deducts_stock_records_out_online_mutation_clears_cart_and_renders_qris_svg(): void
    {
        $initialStock = (int) $this->productA->stock;
        $qty = 2;

        $cartItem = new CartItem;
        $cartItem->forceFill([
            'customer_id' => $this->customer->id,
            'koperasi_id' => $this->kopA->id,
            'product_id' => $this->productA->id,
            'quantity' => $qty,
        ])->save();

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-checkout')
            ->set('notes', 'Ambil jam 13.00')
            ->call('submitCheckout')
            ->assertRedirect();

        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $this->customer->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('pending_payment', $order->status);
        $this->assertSame($initialStock - $qty, (int) $this->productA->fresh()->stock);
        $this->assertDatabaseMissing('cart_items', ['id' => $cartItem->id]);

        $this->assertDatabaseHas('stock_mutations', [
            'koperasi_id' => $this->kopA->id,
            'product_id' => $this->productA->id,
            'type' => 'out_online',
            'quantity' => -$qty,
            'reference_type' => 'order',
            'reference_id' => $order->id,
        ]);

        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertNotEmpty($payment->qris_payload);

        // Halaman QRIS menampilkan SVG & polling status
        $this->actingAs($this->customer, 'customer')
            ->get(route('customer.orders.qris', ['order' => $order->id]))
            ->assertOk()
            ->assertSeeLivewire('ordering::customer-qris-payment')
            ->assertSee('<svg', false)
            ->assertSee('wire:poll.3s="refreshPaymentStatus"', false);
    }

    public function test_qris_payment_component_reflects_settled_status_via_polling(): void
    {
        $cartItem = new CartItem;
        $cartItem->forceFill([
            'customer_id' => $this->customer->id,
            'koperasi_id' => $this->kopA->id,
            'product_id' => $this->productA->id,
            'quantity' => 1,
        ])->save();

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-checkout')
            ->call('submitCheckout');

        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $this->customer->id)
            ->latest('id')
            ->firstOrFail();

        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

        // Simulasikan settlement pembayaran via PaymentWebhookService
        $payloadArray = [
            'event_id' => 'evt-test-settled-001',
            'payment_reference' => $payment->payment_reference,
            'status' => 'settled',
            'amount' => (int) $payment->amount,
        ];
        $rawBody = json_encode($payloadArray, JSON_THROW_ON_ERROR);
        $secret = (string) ($this->kopA->gateway_credentials['webhook_secret'] ?? '');
        $signature = $secret !== '' ? hash_hmac('sha256', $rawBody, $secret) : null;

        app(PaymentWebhookService::class)->handleWebhook($rawBody, $signature, $payloadArray);

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-qris-payment', ['orderId' => $order->id])
            ->call('refreshPaymentStatus')
            ->assertSee('Pembayaran Berhasil (Lunas)');
    }
}
