<?php

namespace Tests\Feature\Pusat;

use App\Http\Middleware\EnsureMfaEnabled;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Modules\Pos\Services\CashierShiftService;
use App\Modules\Pos\Services\PosService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PusatDashboardAndMfaTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $adminKopA;

    private User $kasirKopA;

    private Koperasi $kopA;

    private Customer $customer;

    private Product $productA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        config(['koperasi.enforce_mfa' => true]);

        $this->superAdmin = User::query()->where('email', 'pusat@koperasi.test')->firstOrFail();
        if ($this->superAdmin->two_factor_confirmed_at === null) {
            $this->superAdmin->forceFill(['two_factor_confirmed_at' => now()])->save();
        }

        $this->adminKopA = User::query()->where('email', 'admin.yonif501@koperasi.test')->firstOrFail();
        if ($this->adminKopA->two_factor_confirmed_at === null) {
            $this->adminKopA->forceFill(['two_factor_confirmed_at' => now()])->save();
        }

        $this->kasirKopA = User::query()->where('email', 'kasir.yonif501@koperasi.test')->firstOrFail();
        $this->kopA = Koperasi::query()->where('slug', 'primkopad-yonif-501')->firstOrFail();
        $this->customer = Customer::query()->where('email', 'budi@anggota.test')->firstOrFail();
        $this->productA = Product::query()->withoutGlobalScope('koperasi')
            ->where('koperasi_id', $this->kopA->id)
            ->orderBy('id')
            ->firstOrFail();
    }

    public function test_pusat_dashboard_enforces_super_admin_role_and_mfa(): void
    {
        // Tamu diarahkan ke login
        $this->get(route('pusat.dashboard'))->assertRedirect(route('login'));

        // Admin Koperasi (meski MFA aktif) dan Kasir ditolak 403
        $this->actingAs($this->adminKopA, 'web')
            ->get(route('pusat.dashboard'))
            ->assertForbidden();

        $this->actingAs($this->kasirKopA, 'web')
            ->get(route('pusat.dashboard'))
            ->assertForbidden();

        // Super Admin tanpa MFA aktif diarahkan ke pengaturan keamanan
        $unverifiedMfaAdmin = User::factory()->create([
            'role' => 'super_admin',
            'two_factor_confirmed_at' => null,
            'mfa_secret' => null,
        ]);

        $expectedSetupRoute = EnsureMfaEnabled::setupRouteName();

        $response = $this->actingAs($unverifiedMfaAdmin, 'web')
            ->get(route('pusat.dashboard'));

        if ($expectedSetupRoute !== null) {
            $response->assertRedirect(route($expectedSetupRoute));
        } else {
            $response->assertForbidden();
        }

        // Super Admin dengan MFA aktif dapat mengakses dashboard pusat
        $this->actingAs($this->superAdmin, 'web')
            ->get(route('pusat.dashboard'))
            ->assertOk()
            ->assertSeeLivewire('reporting::pusat-dashboard')
            ->assertSee('Primkopad Yonif 501')
            ->assertSee('Primkopal Lantamal V');
    }

    public function test_pusat_dashboard_aggregates_national_sales_across_channels(): void
    {
        app(CashierShiftService::class)->open($this->kopA, $this->kasirKopA, 100000);
        $price = (int) $this->productA->price;

        app(PosService::class)->checkout(
            koperasi: $this->kopA,
            cashier: $this->kasirKopA,
            items: [$this->productA->id => 2],
            paymentMethod: 'cash',
            amountPaid: $price * 2,
        );

        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->kopA->id,
            'customer_id' => $this->customer->id,
            'order_number' => 'ORD-PST-001',
            'status' => 'paid',
            'total_amount' => 75000,
        ])->save();

        $expectedTotal = ($price * 2) + 75000;

        Livewire::actingAs($this->superAdmin, 'web')
            ->test('reporting::pusat-dashboard')
            ->call('applyPreset', 'today')
            ->assertSee('Rp '.number_format($expectedTotal, 0, ',', '.'))
            ->assertSee('Primkopad Yonif 501');
    }
}
