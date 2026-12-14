<?php

namespace Tests\Feature\Koperasi;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Koperasi;
use App\Models\Product;
use App\Models\ReportSnapshot;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Pos\Services\CashierShiftService;
use App\Modules\Pos\Services\PosService;
use App\Modules\Pos\Services\PosVoidService;
use App\Modules\Pusat\Services\KoperasiManagementService;
use App\Modules\Reporting\Services\KoperasiSalesReportService;
use App\Support\Tenancy\KoperasiContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN ISOLASI TENANT, POS TUNAI/VOID, & LAPORAN KOPERASI
 * ============================================================================
 * Fungsi:
 *   Memverifikasi pilar inti operasional Lingkup Koperasi pasca perombakan:
 *   1. Isolasi data lintas tenant (Koperasi A tidak pernah melihat data/rute Koperasi B,
 *      dan koperasi berstatus inactive otomatis terblokir).
 *   2. Alur penuh Shift Kasir -> POS Tunai -> Pengajuan & Persetujuan Void -> Tutup Shift.
 *   3. Agregasi laporan penjualan, idempotensi `reports:snapshot-daily`, serta ekspor
 *      CSV (UTF-8 BOM) & cetak/PDF khusus Admin Koperasi.
 *
 * Korelasi:
 *   - Modul  : Pos, Reporting, Catalog, Support/Tenancy.
 *   - Tabel  : koperasis, users, products, cashier_shifts, sales, stock_mutations, report_snapshots.
 * ============================================================================
 */
class TenantIsolationAndOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Koperasi $kopA;

    private Koperasi $kopB;

    private User $adminA;

    private User $kasirA;

    private User $adminB;

    private Product $productA;

    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();

        config(['koperasi.enforce_mfa' => false]);
        $this->seed(DatabaseSeeder::class);

        $this->superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();
        $manager = app(KoperasiManagementService::class);

        $a = $manager->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Alpha', 'address' => 'Jl. Alpha No. 1'],
            adminData: ['name' => 'Admin Alpha', 'email' => 'admin.alpha@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );
        $b = $manager->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopal Bravo', 'address' => 'Jl. Bravo No. 2'],
            adminData: ['name' => 'Admin Bravo', 'email' => 'admin.bravo@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        $this->kopA = $a['koperasi'];
        $this->adminA = $a['admin'];
        $this->kopB = $b['koperasi'];
        $this->adminB = $b['admin'];

        // Buat 1 kasir aktif untuk Koperasi A
        $this->kasirA = new User;
        $this->kasirA->forceFill([
            'koperasi_id' => $this->kopA->id,
            'name' => 'Kasir Alpha',
            'email' => 'kasir.alpha@koperasi.test',
            'email_verified_at' => now(),
            'password' => Hash::make('Password123!'),
            'role' => 'kasir',
            'is_active' => true,
        ])->save();

        $category = Category::query()->whereNull('koperasi_id')->firstOrFail();
        $unit = Unit::query()->firstOrFail();

        $this->productA = new Product;
        $this->productA->forceFill([
            'koperasi_id' => $this->kopA->id,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'name' => 'Beras Alpha 5kg',
            'slug' => 'beras-alpha-5kg',
            'price' => 75000,
            'cost_price' => 65000,
            'stock' => 20,
            'is_available' => true,
        ])->save();

        $this->productB = new Product;
        $this->productB->forceFill([
            'koperasi_id' => $this->kopB->id,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'name' => 'Minyak Bravo 2L',
            'slug' => 'minyak-bravo-2l',
            'price' => 38000,
            'cost_price' => 32000,
            'stock' => 15,
            'is_available' => true,
        ])->save();
    }

    public function test_strict_tenant_isolation_blocks_cross_koperasi_access_and_queries(): void
    {
        // Admin A boleh membuka portal Koperasi A, tetapi wajib ditolak (403) pada Koperasi B
        $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.dashboard', ['koperasi' => $this->kopA->slug]))
            ->assertOk();

        $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.dashboard', ['koperasi' => $this->kopB->slug]))
            ->assertForbidden();

        // Global scope BelongsToKoperasi otomatis menyaring query Product pada KoperasiContext aktif
        app(KoperasiContext::class)->set($this->kopA);
        $visibleIds = Product::query()->pluck('id')->all();
        $this->assertSame([$this->productA->id], $visibleIds);

        // Jika Koperasi A ditangguhkan oleh Pusat, akses portal Koperasi A otomatis ditolak
        app(KoperasiManagementService::class)->setStatus($this->kopA, 'inactive', $this->superAdmin);
        $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.dashboard', ['koperasi' => $this->kopA->slug]))
            ->assertForbidden();
    }

    public function test_pos_cash_checkout_void_approval_and_sales_reporting_work_end_to_end(): void
    {
        $shifts = app(CashierShiftService::class);
        $pos = app(PosService::class);
        $voids = app(PosVoidService::class);

        // 1. Buka shift kasir A dengan modal awal Rp 100.000
        $shift = $shifts->open($this->kopA, $this->kasirA, 100000);

        // 2. Transaksi POS Tunai sah (2 unit @ Rp 75.000 = Rp 150.000)
        $validSale = $pos->checkout(
            koperasi: $this->kopA,
            cashier: $this->kasirA,
            items: [$this->productA->id => 2],
            paymentMethod: 'cash',
            amountPaid: 200000,
        );
        $this->assertSame('paid', $validSale->status);
        $this->assertSame(50000, (int) $validSale->change_amount);
        $this->assertSame(18, (int) $this->productA->fresh()->stock);

        // 3. Transaksi kedua lalu diajukan & disetujui void -> stok kembali +1
        $voidSale = $pos->checkout(
            koperasi: $this->kopA,
            cashier: $this->kasirA,
            items: [$this->productA->id => 1],
            paymentMethod: 'cash',
            amountPaid: 75000,
        );
        $this->assertSame(17, (int) $this->productA->fresh()->stock);

        $voids->requestVoid($this->kopA, $voidSale, $this->kasirA, 'Salah input kasir');
        $voids->approveVoid($this->kopA, $voidSale->fresh(), $this->adminA, 'Disetujui admin');
        $this->assertSame('voided', $voidSale->fresh()->status);
        $this->assertSame(18, (int) $this->productA->fresh()->stock);

        // 4. Tutup shift: ekspektasi kas = 100.000 + 150.000 = 250.000
        $closed = $shifts->close($this->kopA, $shift, $this->kasirA, 250000);
        $this->assertSame(250000, (int) $closed->expected_cash);
        $this->assertSame(0, (int) $closed->difference);

        // 5. Laporan penjualan hanya menghitung transaksi sah (mengabaikan transaksi voided)
        $today = now((string) config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d');
        $report = app(KoperasiSalesReportService::class)->build($this->kopA, $today, $today, 'all');

        $this->assertSame(150000, $report['summary']['total_sales']);
        $this->assertSame(1, $report['summary']['total_transactions']);
        $this->assertSame(130000, $report['summary']['pos_cogs']);
        $this->assertSame(20000, $report['summary']['pos_gross_profit']);

        // 6. Snapshot harian bersifat idempoten
        $this->artisan('reports:snapshot-daily', ['--date' => $today])->assertSuccessful();
        $this->artisan('reports:snapshot-daily', ['--date' => $today])->assertSuccessful();

        $snapshot = ReportSnapshot::query()
            ->where('koperasi_id', $this->kopA->id)
            ->whereDate('date', $today)
            ->firstOrFail();
        $this->assertSame(150000, (int) $snapshot->total_sales);
        $this->assertSame(1, (int) $snapshot->total_pos_orders);

        // 7. Ekspor CSV/PDF hanya boleh oleh Admin Koperasi (Kasir ditolak 403)
        $this->actingAs($this->kasirA, 'web')
            ->get(route('koperasi.reports.export.csv', ['koperasi' => $this->kopA->slug, 'start' => $today, 'end' => $today]))
            ->assertForbidden();

        $csv = $this->actingAs($this->adminA, 'web')
            ->get(route('koperasi.reports.export.csv', ['koperasi' => $this->kopA->slug, 'start' => $today, 'end' => $today]));
        $csv->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());
        $this->assertStringContainsString($validSale->invoice_number, $csv->streamedContent());
        $this->assertTrue(AuditLog::query()->where('action', 'report_exported_csv')->exists());
    }
}
