<?php

namespace Tests\Feature\Pelanggan;

use App\Models\Koperasi;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogAndCartTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_koperasi_catalog_page_is_accessible_and_inactive_returns_404(): void
    {
        $this->seed(DatabaseSeeder::class);

        $active = Koperasi::query()->where('status', 'active')->first();
        if ($active instanceof Koperasi) {
            $this->get(route('customer.catalog.index', ['koperasi' => $active->slug]))
                ->assertOk();
        }

        $inactive = Koperasi::query()->where('status', '!=', 'active')->first();
        if (! $inactive instanceof Koperasi) {
            $inactive = new Koperasi;
            $inactive->forceFill([
                'name' => 'Koperasi Nonaktif Test',
                'slug' => 'koperasi-nonaktif-test',
                'address' => 'Jl. Uji Coba No. 1',
                'phone' => '081234567890',
                'bank_name' => 'BRI',
                'bank_account_number' => '1234567890',
                'gateway_merchant_id' => 'MERCHANT-TEST-01',
                'gateway_credentials' => [],
                'open_time' => '08:00',
                'close_time' => '17:00',
                'status' => 'inactive',
            ])->save();
        }

        $this->get(route('customer.catalog.index', ['koperasi' => $inactive->slug]))
            ->assertNotFound();
    }
}