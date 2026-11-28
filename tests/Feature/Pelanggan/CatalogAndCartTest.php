<?php

namespace Tests\Feature\Pelanggan;

use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogAndCartTest extends TestCase
{
    use RefreshDatabase;

    private Koperasi $kopA;

    private Koperasi $kopB;

    private Customer $customer;

    private Product $productA;

    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->kopA = Koperasi::query()->where('slug', 'primkopad-yonif-501')->firstOrFail();
        $this->kopB = Koperasi::query()->where('slug', 'primkopal-lantamal-v')->firstOrFail();
        $this->customer = Customer::query()->where('email', 'budi@anggota.test')->firstOrFail();

        $this->productA = Product::query()->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $this->kopA->id)
            ->where('is_available', true)
            ->orderBy('id')
            ->firstOrFail();

        $this->productB = Product::query()->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $this->kopB->id)
            ->where('is_available', true)
            ->orderBy('id')
            ->firstOrFail();
    }

    public function test_public_catalog_shows_only_active_products_of_selected_active_koperasi(): void
    {
        $inactiveProduct = new Product;
        $inactiveProduct->forceFill([
            'koperasi_id' => $this->kopA->id,
            'category_id' => $this->productA->category_id,
            'unit_id' => $this->productA->unit_id,
            'name' => 'Produk Rahasia Tidak Tersedia',
            'slug' => 'produk-rahasia-tidak-tersedia',
            'barcode' => '8990001112223',
            'price' => 15000,
            'cost_price' => 10000,
            'stock' => 50,
            'is_available' => false,
        ])->save();

        $this->get(route('customer.catalog.index', ['koperasi' => $this->kopA->slug]))
            ->assertOk()
            ->assertSeeLivewire('ordering::customer-catalog')
            ->assertSee($this->productA->name)
            ->assertDontSee('Produk Rahasia Tidak Tersedia')
            ->assertDontSee($this->productB->name);

        // Koperasi nonaktif mengembalikan 404
        $this->kopB->forceFill(['status' => 'inactive'])->save();
        $this->get(route('customer.catalog.index', ['koperasi' => $this->kopB->slug]))
            ->assertNotFound();
    }

    public function test_guest_clicking_add_to_cart_is_redirected_to_customer_login(): void
    {
        Livewire::test('ordering::customer-catalog', ['koperasiId' => $this->kopA->id, 'koperasiSlug' => $this->kopA->slug])
            ->call('addToCart', $this->productA->id)
            ->assertRedirect(route('customer.login'));
    }

    public function test_customer_can_manage_cart_and_switching_koperasi_clears_old_cart_with_notification(): void
    {
        // Tambah produk Koperasi A
        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-catalog', ['koperasiId' => $this->kopA->id, 'koperasiSlug' => $this->kopA->slug])
            ->call('addToCart', $this->productA->id)
            ->call('addToCart', $this->productA->id)
            ->assertSet('cartCount', 2);

        $this->assertDatabaseHas('cart_items', [
            'customer_id' => $this->customer->id,
            'koperasi_id' => $this->kopA->id,
            'product_id' => $this->productA->id,
            'quantity' => 2,
        ]);

        // Pindah belanja ke Koperasi B -> keranjang Koperasi A otomatis dibersihkan + notifikasi in-app
        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-catalog', ['koperasiId' => $this->kopB->id, 'koperasiSlug' => $this->kopB->slug])
            ->call('addToCart', $this->productB->id)
            ->assertSet('cartCount', 1);

        $this->assertDatabaseMissing('cart_items', [
            'customer_id' => $this->customer->id,
            'koperasi_id' => $this->kopA->id,
        ]);
        $this->assertDatabaseHas('cart_items', [
            'customer_id' => $this->customer->id,
            'koperasi_id' => $this->kopB->id,
            'product_id' => $this->productB->id,
            'quantity' => 1,
        ]);
        $this->assertSame(1, $this->customer->fresh()->unreadNotifications()->count());

        // Ubah jumlah & hapus item di halaman Keranjang
        $cartItemId = (int) CartItem::query()->where('customer_id', $this->customer->id)->value('id');

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-cart')
            ->assertSee($this->productB->name)
            ->call('increment', $cartItemId, 1);

        $this->assertDatabaseHas('cart_items', ['id' => $cartItemId, 'quantity' => 2]);

        Livewire::actingAs($this->customer, 'customer')
            ->test('ordering::customer-cart')
            ->call('remove', $cartItemId);

        $this->assertDatabaseMissing('cart_items', ['id' => $cartItemId]);
    }
}
