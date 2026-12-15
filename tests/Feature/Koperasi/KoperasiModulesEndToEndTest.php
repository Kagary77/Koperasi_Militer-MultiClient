<?php

namespace Tests\Feature\Koperasi;

use App\Models\AuditLog;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMutation;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Catalog\Notifications\CartItemRemovedNotification;
use App\Modules\Ordering\Notifications\ComplaintRespondedNotification;
use App\Modules\Ordering\Notifications\OrderStatusChangedNotification;
use App\Modules\Ordering\Services\CustomerCartService;
use App\Modules\Ordering\Services\EmployeeService;
use App\Modules\Pos\Services\CashierShiftService;
use App\Modules\Pos\Services\PosService;
use App\Modules\Pos\Services\PosVoidService;
use App\Modules\Pusat\Services\KoperasiManagementService;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN TERPADU LINGKUP KOPERASI (TAHAP K1–K4)
 * ============================================================================
 * Fungsi:
 *   Memverifikasi seluruh hasil penyempurnaan & penyelarasan lingkup Koperasi:
 *   1. K1: Dashboard KPI real-time (omzet WIB, stok kritis, antrean), proteksi
 *          Admin Koperasi aktif terakhir, serta auto-logout staf nonaktif.
 *   2. K2: Anti-duplikasi kategori lokal vs global Pusat, mutasi stok awal
 *          otomatis, pencegahan stok negatif, dan sakelar UC-13 oleh Kasir yang
 *          menginvalidasi keranjang pelanggan + mengirim Email.
 *   3. K3: Alur Void (ajukan -> tolak -> ajukan -> setujui -> refund selesai),
 *          tampilan alasan kasir pada `pos::void-approvals`, serta isolasi struk lintas tenant.
 *   4. K4: `ordering::order-manager` (rincian PPN/biaya), `ordering::complaint-manager`
 *          (email & lampiran), dan `reporting::sales-report` + ekspor PDF/CSV.
 *
 * Korelasi:
 *   - Modul : Catalog, Ordering, Pos, Reporting, Support/Tenancy.
 * ============================================================================
 */
class KoperasiModulesEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Koperasi $kopA;

    private Koperasi $kopB;

    private User $adminA;

    private User $kasirA;

    private User $adminB;

    private Customer $customer;

    private Category $globalCategory;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        config(['koperasi.enforce_mfa' => false]);
        $this->seed(DatabaseSeeder::class);

        $this->superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();
        $manager = app(KoperasiManagementService::class);

        $a = $manager->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Koperasi A', 'address' => 'Jl. Satuan A No. 1'],
            adminData: ['name' => 'Admin A', 'email' => 'admin.a@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );
        $b = $manager->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopal Koperasi B', 'address' => 'Jl. Satuan B No. 2'],
            adminData: ['name' => 'Admin B', 'email' => 'admin.b@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        $this->kopA = $a['koperasi'];
        $this->adminA = $a['admin'];
        $this->kopB = $b['koperasi'];
        $this->adminB = $b['admin'];

        $this->kasirA = app(EmployeeService::class)->create($this->kopA, [
            'name' => 'Kasir A',
            'email' => 'kasir.a@koperasi.test',
            'role' => 'kasir',
            'password' => 'Password123!',
        ], $this->adminA);

        $this->customer = new Customer;
        $this->customer->forceFill([
            'name' => 'Serka Anggota Uji',
            'email' => 'anggota.uji@koperasi.test',
            'email_verified_at' => now(),
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ])->save();

        $this->globalCategory = Category::query()->whereNull('koperasi_id')->firstOrFail();
        $this->unit = Unit::query()->firstOrFail();
    }

    public function test_koperasi_dashboard_kpis_last_admin_guard_and_inactive_staff_auto_logout(): void
    {
        // Buat 1 produk stok menipis (<= 5) agar tampil pada peringatan dashboard
        $lowProduct = new Product;
        $lowProduct->forceFill([
            'koperasi_id' => $this->kopA->id,
            'category_id' => $this->globalCategory->id,
            'unit_id' => $this->unit->id,
            'name' => 'Telur Ayam 1kg',
            'slug' => 'telur-ayam-1kg',
            'price' => 28000,
            'cost_price' => 24000,
            'stock' => 3,
            'is_available' => true,
        ])->save();

        // Dashboard Koperasi merender metrik KPI & peringatan stok kritis
        $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.dashboard', ['koperasi' => $this->kopA->slug]))
            ->assertOk()
            ->assertSee('Omzet Hari Ini (WIB)')
            ->assertSee('Telur Ayam 1kg');

        // Nonaktifkan Kasir A -> saat mencoba membuka portal, sesi otomatis diputus & dialihkan ke login
        app(EmployeeService::class)->setActive($this->kopA, $this->kasirA, false, $this->adminA);

        $this->actingAs($this->kasirA->fresh(), 'web')
            ->get(route('koperasi.dashboard', ['koperasi' => $this->kopA->slug]))
            ->assertRedirect(route('login'));
        $this->assertGuest('web');

        // Proteksi Admin Koperasi aktif terakhir: tidak boleh diturunkan perannya menjadi kasir
        $this->expectException(DomainException::class);
        app(EmployeeService::class)->update($this->kopA, $this->adminA, [
            'name' => $this->adminA->name,
            'email' => $this->adminA->email,
            'role' => 'kasir',
        ], $this->adminA);
    }

    public function test_catalog_category_anti_duplicate_initial_stock_mutation_and_kasir_toggle_invalidation(): void
    {
        Notification::fake();

        // 1. Kategori lokal yang menabrak nama kategori global Pusat wajib ditolak
        Livewire::actingAs($this->adminA, 'web')
            ->test('catalog::product-manager', ['koperasiId' => $this->kopA->id])
            ->set('newCategoryName', $this->globalCategory->name)
            ->call('addCategory')
            ->assertHasErrors('newCategoryName')
            ->set('newCategoryName', 'Atribut Lapangan')
            ->call('addCategory')
            ->assertHasNoErrors();

        // 2. Pembuatan produk baru dengan stok awal 5 otomatis mencatat mutasi stok awal (+5)
        Livewire::actingAs($this->adminA, 'web')
            ->test('catalog::product-manager', ['koperasiId' => $this->kopA->id])
            ->set('name', 'Kaus Kaki PDL')
            ->set('categoryId', $this->globalCategory->id)
            ->set('unitId', $this->unit->id)
            ->set('price', 25000)
            ->set('costPrice', 18000)
            ->set('stock', 5)
            ->call('saveProduct')
            ->assertHasNoErrors();

        $product = Product::query()->withoutGlobalScope('koperasi')->where('slug', 'kaus-kaki-pdl')->firstOrFail();
        $this->assertTrue(
            StockMutation::query()
                ->withoutGlobalScope('koperasi')
                ->where('product_id', $product->id)
                ->where('type', 'in')
                ->where('quantity', 5)
                ->exists(),
        );

        // 3. Penyesuaian stok keluar melebihi stok (6 > 5) ditolak; stok masuk +3 berhasil (5 -> 8)
        Livewire::actingAs($this->adminA, 'web')
            ->test('catalog::product-manager', ['koperasiId' => $this->kopA->id])
            ->call('startAdjustment', $product->id)
            ->set('adjustmentType', 'out')
            ->set('adjustmentQty', 6)
            ->set('adjustmentNotes', 'Tes stok negatif')
            ->call('submitAdjustment')
            ->assertHasErrors('adjustment')
            ->set('adjustmentType', 'in')
            ->set('adjustmentQty', 3)
            ->set('adjustmentNotes', 'Restock gudang')
            ->call('submitAdjustment')
            ->assertHasNoErrors();

        $this->assertSame(8, (int) $product->fresh()->stock);

        // 4. Pelanggan menaruh produk di keranjang, lalu Kasir menekan sakelar Habis (UC-13)
        app(CustomerCartService::class)->addItem($this->customer, $this->kopA, $product->id, 2);

        Livewire::actingAs($this->kasirA, 'web')
            ->test('catalog::product-manager', ['koperasiId' => $this->kopA->id])
            ->call('toggleAvailability', $product->id)
            ->assertHasNoErrors();

        $this->assertFalse((bool) $product->fresh()->is_available);
        $this->assertSame(0, CartItem::query()->withoutGlobalScope('koperasi')->count());
        Notification::assertSentTo($this->customer, CartItemRemovedNotification::class);
    }

    public function test_pos_void_rejection_refund_flow_and_receipt_tenant_isolation(): void
    {
        $product = new Product;
        $product->forceFill([
            'koperasi_id' => $this->kopA->id,
            'category_id' => $this->globalCategory->id,
            'unit_id' => $this->unit->id,
            'name' => 'Air Mineral 600ml',
            'slug' => 'air-mineral-600ml',
            'price' => 5000,
            'cost_price' => 3000,
            'stock' => 10,
            'is_available' => true,
        ])->save();

        app(CashierShiftService::class)->open($this->kopA, $this->kasirA, 50000);
        $sale = app(PosService::class)->checkout(
            koperasi: $this->kopA,
            cashier: $this->kasirA,
            items: [$product->id => 2],
            paymentMethod: 'cash',
            amountPaid: 10000,
        );
        $this->assertSame(8, (int) $product->fresh()->stock);

        // 1. Kasir ajukan void -> alasan muncul pada panel Admin `pos::void-approvals` -> Admin menolak
        app(PosVoidService::class)->requestVoid($this->kopA, $sale, $this->kasirA, 'Pembeli batal ambil barang');

        Livewire::actingAs($this->adminA, 'web')
            ->test('pos::void-approvals', ['koperasiId' => $this->kopA->id])
            ->assertSee('Pembeli batal ambil barang')
            ->set("notes.{$sale->id}", 'Barang sudah dibawa pembeli')
            ->call('reject', $sale->id)
            ->assertHasNoErrors();

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame(8, (int) $product->fresh()->stock);

        // 2. Kasir ajukan void lagi -> Admin setujui (stok kembali 8 -> 10) -> Admin tandai refunded (stok tetap 10)
        app(PosVoidService::class)->requestVoid($this->kopA, $sale->fresh(), $this->kasirA, 'Salah scan item');

        Livewire::actingAs($this->adminA, 'web')
            ->test('pos::void-approvals', ['koperasiId' => $this->kopA->id])
            ->set("notes.{$sale->id}", 'Disetujui sesuai pemeriksaan CCTV')
            ->call('approve', $sale->id)
            ->assertHasNoErrors()
            ->set("notes.{$sale->id}", 'Tunai Rp 10.000 dikembalikan sesuai SOP 1x24 jam')
            ->call('markRefunded', $sale->id)
            ->assertHasNoErrors();

        $this->assertSame('refunded', $sale->fresh()->status);
        $this->assertSame(10, (int) $product->fresh()->stock);

        // 3. Cetak struk berhasil untuk Admin A, tetapi 403 bagi Admin B (lintas tenant)
        $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.pos.receipt', ['koperasi' => $this->kopA->slug, 'sale' => $sale->id]))
            ->assertOk()
            ->assertSee($sale->invoice_number)
            ->assertSee('WIB');

        $this->actingAs($this->adminB, 'web')
            ->get(route('koperasi.pos.receipt', ['koperasi' => $this->kopA->slug, 'sale' => $sale->id]))
            ->assertForbidden();

        // Admin B mengakses URL koperasinya sendiri dengan ID transaksi milik Koperasi A -> wajib 404
        $this->actingAs($this->adminB, 'web')
            ->get(route('koperasi.pos.receipt', ['koperasi' => $this->kopB->slug, 'sale' => $sale->id]))
            ->assertNotFound();
    }

    public function test_koperasi_order_manager_complaint_manager_and_reporting_pdf_work_end_to_end(): void
    {
        Notification::fake();

        $product = new Product;
        $product->forceFill([
            'koperasi_id' => $this->kopA->id,
            'category_id' => $this->globalCategory->id,
            'unit_id' => $this->unit->id,
            'name' => 'Beras Premium 5kg',
            'slug' => 'beras-premium-5kg',
            'price' => 70000,
            'cost_price' => 60000,
            'stock' => 10,
            'is_available' => true,
        ])->save();

        // 1. Pesanan online lunas lengkap dengan snapshot PPN & biaya layanan nasional
        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->kopA->id,
            'customer_id' => $this->customer->id,
            'order_number' => 'ORD-KOP-901',
            'status' => 'paid',
            'tax_rate_snapshot' => 11.0,
            'total_tax' => 7700,
            'total_fee' => 1000,
            'total_amount' => 78700,
        ])->save();

        $orderItem = new OrderItem;
        $orderItem->forceFill([
            'koperasi_id' => $this->kopA->id,
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price_snapshot' => 70000,
            'quantity' => 1,
            'subtotal' => 70000,
        ])->save();

        // Order manager menampilkan surel pemesan, rincian PPN/biaya, dan memajukan status sampai completed
        Livewire::actingAs($this->adminA, 'web')
            ->test('ordering::order-manager', ['koperasiId' => $this->kopA->id])
            ->assertSee('anggota.uji@koperasi.test')
            ->assertSee('7.700')
            ->call('advance', $order->id, 'processing')
            ->call('advance', $order->id, 'ready')
            ->call('advance', $order->id, 'completed')
            ->assertHasNoErrors();

        $this->assertSame('completed', $order->fresh()->status);
        Notification::assertSentTo($this->customer, OrderStatusChangedNotification::class);

        // 2. Pengaduan pelanggan ditanggapi lewat `ordering::complaint-manager`
        $complaint = new Complaint;
        $complaint->forceFill([
            'koperasi_id' => $this->kopA->id,
            'customer_id' => $this->customer->id,
            'order_id' => $order->id,
            'category' => 'service',
            'subject' => 'Waktu tunggu loket',
            'description' => 'Mohon informasi estimasi pengambilan lebih jelas.',
            'status' => 'open',
        ])->save();

        Livewire::actingAs($this->adminA, 'web')
            ->test('ordering::complaint-manager', ['koperasiId' => $this->kopA->id])
            ->assertSee('anggota.uji@koperasi.test')
            ->assertSee('ORD-KOP-901')
            ->set("targetStatuses.{$complaint->id}", 'resolved')
            ->set("responses.{$complaint->id}", 'Terima kasih masukannya, loket pengambilan kini buka lebih awal.')
            ->call('submitResponse', $complaint->id)
            ->assertHasNoErrors();

        $this->assertSame('resolved', $complaint->fresh()->status);
        Notification::assertSentTo($this->customer, ComplaintRespondedNotification::class);

        // 3. Laporan interaktif & cetak PDF memuat omzet online, PPN, dan mencatat AuditLog
        $today = now((string) config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d');

        Livewire::actingAs($this->adminA, 'web')
            ->test('reporting::sales-report', [
                'koperasiId' => $this->kopA->id,
                'koperasiSlug' => $this->kopA->slug,
            ])
            ->call('applyPreset', 'today')
            ->assertSee('78.700')
            ->assertSee('7.700');

        $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.reports.export.pdf', [
                'koperasi' => $this->kopA->slug,
                'start' => $today,
                'end' => $today,
                'channel' => 'all',
            ]))
            ->assertOk()
            ->assertSee('ORD-KOP-901')
            ->assertSee('78.700');

        $this->assertTrue(AuditLog::query()->where('action', 'report_exported_pdf')->exists());
    }
}
