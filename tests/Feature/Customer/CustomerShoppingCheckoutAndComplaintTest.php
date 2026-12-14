<?php

namespace Tests\Feature\Customer;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Catalog\Notifications\CartItemRemovedNotification;
use App\Modules\Ordering\Notifications\ComplaintRespondedNotification;
use App\Modules\Ordering\Notifications\OrderStatusChangedNotification;
use App\Modules\Ordering\Services\ComplaintService;
use App\Modules\Ordering\Services\CustomerCartService;
use App\Modules\Ordering\Services\CustomerCheckoutService;
use App\Modules\Pusat\Services\KoperasiManagementService;
use App\Modules\Pusat\Services\NationalTariffService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN END-TO-END BELANJA, CHECKOUT QRIS XENDIT, & PENGADUAN PELANGGAN
 * ============================================================================
 * Fungsi:
 *   Memverifikasi seluruh alur bisnis Portal Pelanggan Tahap P2–P4:
 *   1. Etalase publik (`/k/{slug}`) menampilkan katalog koperasi aktif dan
 *      mengembalikan 404 untuk koperasi nonaktif.
 *   2. Keranjang belanja (`catalog::storefront` & `ordering::cart-view`)
 *      menghitung PPN/biaya nasional dengan tepat serta membatasi stok.
 *   3. Checkout atomik (`ordering::checkout-view`) memotong stok, menginvalidasi
 *      keranjang pelanggan lain bila stok habis, dan menerbitkan QRIS Xendit.
 *   4. Detail pesanan (`ordering::customer-order-detail`) mengisolasi kepemilikan
 *      antar pelanggan, melunasi via simulasi Xendit Sandbox (+ kirim Email),
 *      dan mengembalikan stok saat pembatalan mandiri `pending_payment`.
 *   5. Pengaduan (`ordering::customer-complaints`) menyimpan lampiran bukti WebP,
 *      menampilkan tanggapan Admin Koperasi, dan mengirim notifikasi Email.
 *
 * Korelasi:
 *   - Modul : Catalog, Ordering, Payments, Pusat.
 *   - Tabel : cart_items, orders, order_items, payments, stock_mutations, complaints.
 * ============================================================================
 */
class CustomerShoppingCheckoutAndComplaintTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Koperasi $koperasi;

    private User $adminKoperasi;

    private Customer $customerA;

    private Customer $customerB;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.xendit.secret_key' => 'xnd_development_customer_test_key',
            'services.xendit.webhook_token' => 'customer_test_webhook_token',
            'services.xendit.base_url' => 'https://api.xendit.co',
            'services.xendit.api_version' => '2022-07-31',
            'services.xendit.qris_expiry_seconds' => 900,
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();

        // Tetapkan tarif nasional deterministik (PPN 10%, platform fee Rp 1.000, min transaksi Rp 10.000)
        app(NationalTariffService::class)->update([
            'ppn_rate' => 10,
            'service_fee_rate' => 0,
            'platform_fee_flat' => 1000,
            'min_order_amount' => 10000,
        ], $this->superAdmin);

        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Belanja Test', 'address' => 'Jl. Koperasi No. 10'],
            adminData: ['name' => 'Admin Belanja', 'email' => 'admin.belanja@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        $this->koperasi = $created['koperasi'];
        $this->adminKoperasi = $created['admin'];

        $this->customerA = new Customer;
        $this->customerA->forceFill([
            'name' => 'Serka Pelanggan A',
            'email' => 'pelanggan.a@anggota.test',
            'email_verified_at' => now(),
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ])->save();

        $this->customerB = new Customer;
        $this->customerB->forceFill([
            'name' => 'Pratu Pelanggan B',
            'email' => 'pelanggan.b@anggota.test',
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
            'name' => 'Minyak Goreng 2L',
            'slug' => 'minyak-goreng-2l',
            'price' => 30000,
            'cost_price' => 25000,
            'stock' => 2,
            'is_available' => true,
        ])->save();
    }

    public function test_storefront_and_cart_enforce_stock_limits_and_calculate_national_tariffs(): void
    {
        // Etalase dapat diakses publik
        $this->get(route('customer.catalog.show', ['koperasi' => $this->koperasi->slug]))
            ->assertOk()
            ->assertSee('Minyak Goreng 2L');

        // Tambah 2 unit ke keranjang via Livewire storefront
        Livewire::actingAs($this->customerA, 'customer')
            ->test('catalog::storefront', [
                'koperasiId' => $this->koperasi->id,
                'koperasiSlug' => $this->koperasi->slug,
            ])
            ->call('addToCart', $this->product->id)
            ->call('addToCart', $this->product->id)
            ->assertHasNoErrors();

        // Penambahan unit ke-3 (melebihi stok 2) wajib ditolak
        Livewire::actingAs($this->customerA, 'customer')
            ->test('catalog::storefront', [
                'koperasiId' => $this->koperasi->id,
                'koperasiSlug' => $this->koperasi->slug,
            ])
            ->call('addToCart', $this->product->id)
            ->assertHasErrors('cart');

        // Verifikasi kalkulasi tarif nasional pada ringkasan keranjang:
        // Subtotal = 2 * 30.000 = 60.000 | PPN 10% = 6.000 | Platform Fee = 1.000 | Total = 67.000
        $summary = app(CustomerCartService::class)->summaryForKoperasi($this->customerA, $this->koperasi);
        $this->assertSame(60000, $summary['totals']['subtotal']);
        $this->assertSame(6000, $summary['totals']['total_tax']);
        $this->assertSame(1000, $summary['totals']['total_fee']);
        $this->assertSame(67000, $summary['totals']['total_amount']);
        $this->assertTrue($summary['can_checkout']);

        // Halaman keranjang dapat dirender normal oleh pelanggan terverifikasi
        $this->actingAs($this->customerA, 'customer')
            ->get(route('customer.cart.show', ['koperasi' => $this->koperasi->slug]))
            ->assertOk()
            ->assertSee('67.000');
    }

    public function test_atomic_checkout_invalidates_other_cart_generates_xendit_qris_and_settles(): void
    {
        Notification::fake();

        Http::fake([
            'https://api.xendit.co/qr_codes' => Http::response([
                'id' => 'qr_cust_checkout_001',
                'qr_string' => '000201010212XENDITCUSTOMERQR6304ABCD',
                'expires_at' => now('UTC')->addMinutes(15)->toIso8601String(),
            ], 201),
            'https://api.xendit.co/qr_codes/qr_cust_checkout_001/payments/simulate' => Http::response([
                'id' => 'qrpy_cust_sim_001',
                'qr_id' => 'qr_cust_checkout_001',
                'status' => 'SUCCEEDED',
                'amount' => 67000,
            ], 200),
        ]);

        // Baik Pelanggan A (2 unit) maupun Pelanggan B (1 unit) menaruh produk ke keranjang
        $cartService = app(CustomerCartService::class);
        $cartService->addItem($this->customerA, $this->koperasi, $this->product->id, 2);
        $cartService->addItem($this->customerB, $this->koperasi, $this->product->id, 1);

        // Pelanggan A melakukan checkout -> menghabiskan seluruh stok (2 -> 0)
        Livewire::actingAs($this->customerA, 'customer')
            ->test('ordering::checkout-view', [
                'koperasiId' => $this->koperasi->id,
                'koperasiSlug' => $this->koperasi->slug,
            ])
            ->call('placeOrder')
            ->assertHasNoErrors();

        $order = Order::query()->withoutGlobalScope('koperasi')->where('customer_id', $this->customerA->id)->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame(67000, (int) $order->total_amount);
        $this->assertSame(0, (int) $this->product->fresh()->stock);

        // Keranjang Pelanggan A kosong & keranjang Pelanggan B otomatis diinvalidasi disertai Email
        $this->assertSame(0, CartItem::query()->withoutGlobalScope('koperasi')->count());
        Notification::assertSentTo($this->customerB, CartItemRemovedNotification::class);

        // Tagihan QRIS Xendit otomatis terbentuk
        $payment = Payment::query()->withoutGlobalScope('koperasi')->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('qr_cust_checkout_001', $payment->provider_payment_id);

        // Isolasi kepemilikan: Pelanggan B mendapat 404 saat mencoba membuka pesanan Pelanggan A
        $this->actingAs($this->customerB, 'customer')
            ->get(route('customer.orders.show', ['orderNumber' => $order->order_number]))
            ->assertNotFound();

        // Pelanggan A menjalankan Simulasi Bayar Xendit Sandbox di halaman detail pesanan
        Livewire::actingAs($this->customerA, 'customer')
            ->test('ordering::customer-order-detail', ['orderId' => $order->id])
            ->call('simulateSandboxPayment')
            ->assertHasNoErrors();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertTrue($payment->fresh()->isSettled());
        Notification::assertSentTo($this->customerA, OrderStatusChangedNotification::class);
    }

    public function test_customer_can_cancel_pending_order_and_restore_stock(): void
    {
        app(CustomerCartService::class)->addItem($this->customerA, $this->koperasi, $this->product->id, 1);
        $order = app(CustomerCheckoutService::class)->checkout($this->customerA, $this->koperasi);

        $this->assertSame(1, (int) $this->product->fresh()->stock);

        Livewire::actingAs($this->customerA, 'customer')
            ->test('ordering::customer-order-detail', ['orderId' => $order->id])
            ->call('cancelOrder')
            ->assertHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(2, (int) $this->product->fresh()->stock);
    }

    public function test_customer_can_submit_complaint_with_attachment_and_view_admin_response(): void
    {
        Storage::fake('public');
        Notification::fake();

        // Buat 1 pesanan lunas milik Pelanggan A untuk ditautkan ke pengaduan
        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'customer_id' => $this->customerA->id,
            'order_number' => 'ORD-COMP-001',
            'status' => 'completed',
            'total_amount' => 30000,
        ])->save();

        $photo = UploadedFile::fake()->image('bukti-kemasan.jpg', 640, 480);

        Livewire::actingAs($this->customerA, 'customer')
            ->test('ordering::customer-complaints', ['initialOrderNumber' => 'ORD-COMP-001'])
            ->set('category', 'product_quality')
            ->set('subject', 'Segel kemasan minyak kurang rapat')
            ->set('description', 'Saat saya ambil di loket, tutup botol sedikit rembes di bagian segel atas.')
            ->set('attachment', $photo)
            ->call('submitComplaint')
            ->assertHasNoErrors();

        $complaint = Complaint::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $this->customerA->id)
            ->firstOrFail();

        $this->assertSame($order->id, $complaint->order_id);
        $this->assertSame('open', $complaint->status);
        $this->assertNotNull($complaint->attachment_path);
        Storage::disk('public')->assertExists($complaint->attachment_path);

        // Admin Koperasi menanggapi pengaduan -> notifikasi Email terkirim & tanggapan muncul di Portal Pelanggan
        app(ComplaintService::class)->respond(
            koperasi: $this->koperasi,
            complaint: $complaint,
            admin: $this->adminKoperasi,
            status: 'resolved',
            adminResponse: 'Mohon maaf atas ketidaknyamanannya. Silakan tukar botol baru di loket hari ini.',
        );

        Notification::assertSentTo($this->customerA, ComplaintRespondedNotification::class);

        $this->actingAs($this->customerA, 'customer')
            ->get(route('customer.complaints.index'))
            ->assertOk()
            ->assertSee('Segel kemasan minyak kurang rapat')
            ->assertSee('Silakan tukar botol baru di loket hari ini.');
    }
}
