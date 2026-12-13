<?php

namespace Tests\Feature\Pusat;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Modules\Koperasi\Services\NationalTariffService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NationalGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $adminKopA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->superAdmin = User::query()->where('email', 'pusat@koperasi.test')->firstOrFail();
        $this->adminKopA = User::query()->where('email', 'admin.yonif501@koperasi.test')->firstOrFail();
    }

    public function test_super_admin_can_manage_global_categories_and_national_tariffs(): void
    {
        Livewire::actingAs($this->superAdmin, 'web')
            ->test('koperasi::global-settings-manager')
            ->set('categoryName', 'Perlengkapan Satuan Nasional')
            ->set('categoryActive', true)
            ->call('createCategory')
            ->assertHasNoErrors()
            ->set('ppnRate', '12')
            ->set('serviceFeeRate', '1.5')
            ->set('platformFeeFlat', '1000')
            ->set('minOrderAmount', '10000')
            ->call('saveTariffs')
            ->assertHasNoErrors();

        $this->assertTrue(
            Category::query()->where('name', 'Perlengkapan Satuan Nasional')->exists()
        );

        $tariffs = app(NationalTariffService::class)->current();
        $this->assertSame(12.0, $tariffs['ppn_rate']);
        $this->assertSame(1.5, $tariffs['service_fee_rate']);
        $this->assertSame(1000, $tariffs['platform_fee_flat']);
        $this->assertSame(10000, $tariffs['min_order_amount']);

        $this->assertTrue(
            AuditLog::query()->where('action', 'national_tariff_updated')->exists()
        );
    }

    public function test_super_admin_can_view_audit_logs_and_national_reports(): void
    {
        $this->actingAs($this->superAdmin, 'web')
            ->get(route('pusat.audit-logs.index'))
            ->assertOk();

        $this->actingAs($this->superAdmin, 'web')
            ->get(route('pusat.reports.index'))
            ->assertOk();
    }

    public function test_non_super_admin_cannot_access_national_governance_pages(): void
    {
        $this->actingAs($this->adminKopA, 'web')
            ->get(route('pusat.governance.index'))
            ->assertForbidden();

        $this->actingAs($this->adminKopA, 'web')
            ->get(route('pusat.audit-logs.index'))
            ->assertForbidden();

        $this->actingAs($this->adminKopA, 'web')
            ->get(route('pusat.reports.index'))
            ->assertForbidden();
    }
}