<?php

namespace Tests\Feature\Pusat;

use App\Models\AuditLog;
use App\Models\Koperasi;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class KoperasiManagementTest extends TestCase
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

    public function test_super_admin_can_create_koperasi_with_initial_admin_and_encrypted_qris(): void
    {
        Livewire::actingAs($this->superAdmin, 'web')
            ->test('koperasi::koperasi-manager')
            ->set('showCreateForm', true)
            ->set('name', 'Primkopad Yonif 502')
            ->set('address', 'Jl. Kesatrian No. 2, Malang')
            ->set('phone', '0341-555123')
            ->set('gatewayMerchantId', 'ID10200999888')
            ->set('apiKey', 'secret-api-key-502')
            ->set('webhookSecret', 'secret-webhook-502')
            ->set('adminName', 'Kapten Dimas')
            ->set('adminEmail', 'admin.yonif502@koperasi.test')
            ->set('adminPassword', 'Rahasia123!')
            ->call('createKoperasi')
            ->assertHasNoErrors();

        $koperasi = Koperasi::query()->where('slug', 'primkopad-yonif-502')->firstOrFail();
        $this->assertSame('active', $koperasi->status);
        $this->assertSame('ID10200999888', $koperasi->gateway_merchant_id);
        $this->assertSame('secret-api-key-502', $koperasi->gateway_credentials['api_key'] ?? null);
        $this->assertSame('secret-webhook-502', $koperasi->gateway_credentials['webhook_secret'] ?? null);

        $rawRow = DB::table('koperasis')->where('id', $koperasi->id)->first();
        $this->assertNotSame('ID10200999888', $rawRow->gateway_merchant_id);
        $this->assertStringNotContainsString('secret-api-key-502', (string) $rawRow->gateway_credentials);

        $this->assertDatabaseHas('users', [
            'koperasi_id' => $koperasi->id,
            'email' => 'admin.yonif502@koperasi.test',
            'role' => 'admin_koperasi',
            'is_active' => 1,
        ]);

        $this->assertTrue(
            AuditLog::query()->where('action', 'koperasi_created')->where('koperasi_id', $koperasi->id)->exists()
        );
    }

    public function test_super_admin_can_update_profile_and_suspend_or_activate_koperasi(): void
    {
        $kopA = Koperasi::query()->where('slug', 'primkopad-yonif-501')->firstOrFail();

        Livewire::actingAs($this->superAdmin, 'web')
            ->test('koperasi::koperasi-manager')
            ->call('startEdit', $kopA->id)
            ->set('editName', 'Primkopad Yonif 501 Bajra Yudha')
            ->set('editGatewayMerchantId', 'MRC-YONIF-501')
            ->set('editApiKey', 'new-api-key-501')
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->call('toggleStatus', $kopA->id);

        $fresh = $kopA->fresh();
        $this->assertSame('Primkopad Yonif 501 Bajra Yudha', $fresh->name);
        $this->assertSame('MRC-YONIF-501', $fresh->gateway_merchant_id);
        $this->assertSame('new-api-key-501', $fresh->gateway_credentials['api_key'] ?? null);
        $this->assertSame('inactive', $fresh->status);

        $this->get('/k/'.$fresh->slug)
            ->assertNotFound();
    }

    public function test_non_super_admin_cannot_access_koperasi_management(): void
    {
        $this->actingAs($this->adminKopA, 'web')
            ->get(route('pusat.koperasi.index'))
            ->assertForbidden();
    }
}
