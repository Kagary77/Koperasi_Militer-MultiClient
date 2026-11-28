<?php

namespace Tests\Feature\Pelanggan;

use App\Models\CartItem;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrdersAndComplaintsTest extends TestCase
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

    public function test_customer_can_cancel_pending_payment_order_and_restore_stock_with_return_online_mutation(): void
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
            ->call('submitCheckout');

        $order = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $this->customer->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($initialStock - $qty, (int) $this->productA->fresh()->stock);

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-orders')
            ->assertSee($order->order_number)
            ->set("cancelReasons.{$order->id}", 'Salah pilih jumlah')
            ->call('cancelOrder', $order->id);

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($initialStock, (int) $this->productA->fresh()->stock);

        $this->assertDatabaseHas('stock_mutations', [
            'koperasi_id' => $this->kopA->id,
            'product_id' => $this->productA->id,
            'type' => 'return_online',
            'quantity' => $qty,
            'reference_type' => 'order',
            'reference_id' => $order->id,
        ]);
    }

    public function test_customer_can_submit_and_view_complaints(): void
    {
        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->kopA->id,
            'customer_id' => $this->customer->id,
            'order_number' => 'ORD-TEST-COMPLAINT-01',
            'status' => 'paid',
            'tax_rate_snapshot' => 0,
            'total_tax' => 0,
            'total_fee' => 0,
            'total_amount' => 45000,
        ])->save();

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-complaints', ['orderId' => $order->id])
            ->set('category', 'product_quality')
            ->set('subject', 'Kemasan produk rusak')
            ->set('description', 'Segel kemasan terbuka saat diambil di koperasi.')
            ->call('submitComplaint')
            ->assertSee('Kemasan produk rusak');

        $this->assertDatabaseHas('complaints', [
            'koperasi_id' => $this->kopA->id,
            'customer_id' => $this->customer->id,
            'order_id' => $order->id,
            'category' => 'product_quality',
            'subject' => 'Kemasan produk rusak',
            'status' => 'open',
        ]);

        $this->assertTrue(
            Complaint::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $this->customer->id)
                ->where('subject', 'Kemasan produk rusak')
                ->exists()
        );
    }
}
