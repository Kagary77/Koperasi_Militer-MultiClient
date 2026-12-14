<?php

namespace Tests\Feature\Foundation;

use App\Models\Category;
use App\Models\GlobalSetting;
use App\Models\Koperasi;
use App\Models\Payment;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Pusat\Services\KoperasiManagementService;
use App\Modules\Pusat\Services\NationalTariffService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN FONDASI DATABASE, SEEDER BERSIH, & KEAMANAN ENKRIPSI
 * ============================================================================
 * Fungsi:
 *   Memverifikasi integritas skema MariaDB hasil perombakan Tahap R3:
 *   1. DatabaseSeeder bersih (tanpa data dummy koperasi) dan 100% idempoten.
 *   2. Constraint database `chk_payments_xor` menolak tagihan tanpa target
 *      atau yang mengisi `order_id` dan `sale_id` secara bersamaan.
 *   3. Kredensial override Xendit pada tabel `koperasis` tersimpan terenkripsi
 *      di database dan tidak bocor saat serialisasi model ke array/JSON.
 *
 * Korelasi:
 *   - Migrasi : database/migrations/2026_11_20_000101 s.d. 000105.
 *   - Seeder  : DatabaseSeeder, GlobalSettingSeeder, UnitSeeder, MasterCategorySeeder, SuperAdminSeeder.
 *   - Model   : Koperasi, Payment, GlobalSetting.
 * ============================================================================
 */
class DatabaseAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_seeder_is_idempotent_and_contains_no_dummy_koperasi(): void
    {
        // Jalankan seeder 2 kali berturut-turut untuk memverifikasi idempotensi penuh
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        // Tidak boleh ada koperasi dummy tersisip secara otomatis
        $this->assertSame(0, Koperasi::query()->count());

        // Data master wajib tersedia tepat sesuai jumlah definitif
        $this->assertSame(5, Unit::query()->count());
        $this->assertSame(8, Category::query()->whereNull('koperasi_id')->count());
        $this->assertSame(1, User::query()->where('role', 'super_admin')->count());

        // Kunci pengaturan tarif nasional sinkron dengan NationalTariffService
        $setting = GlobalSetting::query()->find(NationalTariffService::SETTING_KEY);
        $this->assertNotNull($setting);
        $this->assertSame(11.0, (float) $setting->value['ppn_rate']);
    }

    public function test_payments_table_enforces_xor_constraint_between_order_and_sale(): void
    {
        $this->seed(DatabaseSeeder::class);
        $superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();

        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: [
                'name' => 'Primkopad Uji XOR',
                'address' => 'Jl. Kesatrian Uji No. 1',
            ],
            adminData: [
                'name' => 'Admin Uji',
                'email' => 'admin.xor@koperasi.test',
                'password' => 'Password123!',
            ],
            actor: $superAdmin,
        );

        // Kasus pelanggaran XOR: order_id = NULL dan sale_id = NULL wajib ditolak MariaDB
        $this->expectException(QueryException::class);

        $payment = new Payment;
        $payment->forceFill([
            'koperasi_id' => $created['koperasi']->id,
            'order_id' => null,
            'sale_id' => null,
            'provider' => 'xendit',
            'payment_reference' => 'QR-XOR-INVALID-01',
            'amount' => 10000,
            'status' => 'pending',
            'expired_at' => now()->addMinutes(15),
        ])->save();
    }

    public function test_koperasi_xendit_override_credentials_are_encrypted_and_hidden(): void
    {
        $this->seed(DatabaseSeeder::class);
        $superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();

        $plainSecret = 'xnd_development_rahasia_satuan_999';
        $plainToken = 'token_rahasia_satuan_999';

        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: [
                'name' => 'Primkopal Uji Enkripsi',
                'address' => 'Jl. Dermaga Uji No. 2',
                'gateway_merchant_id' => 'MRC-RAHASIA-01',
                'xendit_secret_key' => $plainSecret,
                'xendit_webhook_token' => $plainToken,
            ],
            adminData: [
                'name' => 'Admin Enkripsi',
                'email' => 'admin.enkripsi@koperasi.test',
                'password' => 'Password123!',
            ],
            actor: $superAdmin,
        );

        $koperasi = $created['koperasi']->fresh();

        // 1. Nilai mentah di tabel MariaDB harus berbentuk ciphertext, bukan teks asli
        $rawRow = DB::table('koperasis')->where('id', $koperasi->id)->first();
        $this->assertNotNull($rawRow);
        $this->assertStringNotContainsString($plainSecret, (string) $rawRow->gateway_credentials);
        $this->assertStringNotContainsString($plainToken, (string) $rawRow->gateway_credentials);
        $this->assertStringNotContainsString('MRC-RAHASIA-01', (string) $rawRow->gateway_merchant_id);

        // 2. Pembacaan via atribut Eloquent otomatis didekripsi dengan tepat
        $this->assertTrue($koperasi->usesCustomXendit());
        $this->assertSame($plainSecret, $koperasi->gateway_credentials['xendit_secret_key']);
        $this->assertSame($plainToken, $koperasi->gateway_credentials['xendit_webhook_token']);

        // 3. Serialisasi array/JSON menyembunyikan kolom kredensial sensitif
        $serialized = $koperasi->toArray();
        $this->assertArrayNotHasKey('gateway_credentials', $serialized);
        $this->assertArrayNotHasKey('gateway_merchant_id', $serialized);
    }
}
