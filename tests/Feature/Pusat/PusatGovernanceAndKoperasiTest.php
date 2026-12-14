<?php

namespace Tests\Feature\Pusat;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Koperasi;
use App\Models\User;
use App\Modules\Pusat\Services\GlobalCategoryService;
use App\Modules\Pusat\Services\KoperasiManagementService;
use App\Modules\Pusat\Services\NationalTariffService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN MODUL PUSAT: RUTE, MANAJEMEN KOPERASI, & TATA KELOLA NASIONAL
 * ============================================================================
 * Fungsi:
 *   Memverifikasi seluruh fitur Portal Admin Pusat pasca-konsolidasi Tahap R2A/R2B:
 *   1. Otorisasi 5 rute bersih Portal Pusat (khusus Super Admin).
 *   2. Onboarding koperasi dengan Xendit default terpusat, override & reset Xendit,
 *      serta perubahan status aktif/nonaktif via komponen `pusat::koperasi-manager`.
 *   3. Persistensi tarif nasional di `global_settings` (tetap bertahan setelah Cache::flush)
 *      dan pengelolaan kategori global pada `pusat::global-settings-manager`.
 *   4. Ekspor CSV laporan konsolidasi nasional beserta pencatatan AuditLog.
 *
 * Korelasi:
 *   - Modul  : app/Modules/Pusat/*, routes/pusat.php.
 *   - Tabel  : koperasis, users, categories, global_settings, audit_logs.
 * ============================================================================
 */
class PusatGovernanceAndKoperasiTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        // Nonaktifkan paksaan MFA selama test fitur rute non-MFA agar fokus pada otorisasi peran
        config(['koperasi.enforce_mfa' => false]);

        $this->seed(DatabaseSeeder::class);
        $this->superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();
    }

    public function test_all_pusat_routes_are_accessible_by_super_admin_and_forbidden_for_koperasi_staff(): void
    {
        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopau Lanud Uji', 'address' => 'Jl. Landasan No. 1'],
            adminData: ['name' => 'Admin Lanud', 'email' => 'admin.lanud@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        $pusatRoutes = [
            'pusat.dashboard',
            'pusat.koperasi.index',
            'pusat.governance.index',
            'pusat.audit-logs.index',
            'pusat.reports.index',
        ];

        foreach ($pusatRoutes as $routeName) {
            // Super Admin mendapat HTTP 200 OK
            $this->actingAs($this->superAdmin, 'web')
                ->get(route($routeName))
                ->assertOk();

            // Admin Koperasi wajib ditolak HTTP 403 Forbidden
            $this->actingAs($created['admin'], 'web')
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    public function test_super_admin_can_onboard_update_reset_xendit_and_toggle_koperasi_via_livewire(): void
    {
        // 1. Onboarding koperasi baru tanpa override Xendit (otomatis pakai default .env)
        Livewire::actingAs($this->superAdmin, 'web')
            ->test('pusat::koperasi-manager')
            ->call('toggleCreateForm')
            ->set('name', 'Primkopad Yonif 505')
            ->set('email', 'kontak@yonif505.koperasi.test')
            ->set('address', 'Jl. Kesatrian 505, Malang')
            ->set('adminName', 'Kapten Andi')
            ->set('adminEmail', 'admin.yonif505@koperasi.test')
            ->set('adminPassword', 'Rahasia123!')
            ->call('createKoperasi')
            ->assertHasNoErrors();

        $koperasi = Koperasi::query()->where('slug', 'primkopad-yonif-505')->firstOrFail();
        $this->assertFalse($koperasi->usesCustomXendit());
        $this->assertNull($koperasi->gateway_credentials);
        $this->assertTrue(User::query()->where('email', 'admin.yonif505@koperasi.test')->where('koperasi_id', $koperasi->id)->exists());

        // 2. Tambahkan override Xendit lalu reset kembali ke default pusat
        Livewire::actingAs($this->superAdmin, 'web')
            ->test('pusat::koperasi-manager')
            ->call('startEdit', $koperasi->id)
            ->set('editXenditSecretKey', 'xnd_development_override_505')
            ->set('editXenditWebhookToken', 'token_override_505')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertTrue($koperasi->fresh()->usesCustomXendit());

        Livewire::actingAs($this->superAdmin, 'web')
            ->test('pusat::koperasi-manager')
            ->call('startEdit', $koperasi->id)
            ->set('resetCustomGateway', true)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertFalse($koperasi->fresh()->usesCustomXendit());

        // 3. Penangguhan status operasional koperasi
        Livewire::actingAs($this->superAdmin, 'web')
            ->test('pusat::koperasi-manager')
            ->call('toggleStatus', $koperasi->id);

        $this->assertSame('inactive', $koperasi->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'koperasi_created')->where('koperasi_id', $koperasi->id)->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'koperasi_status_changed')->where('koperasi_id', $koperasi->id)->exists());
    }

    public function test_national_tariffs_persist_in_database_after_cache_flush_and_global_categories_work(): void
    {
        // Simpan tarif nasional baru melalui komponen Livewire
        Livewire::actingAs($this->superAdmin, 'web')
            ->test('pusat::global-settings-manager')
            ->set('ppnRate', '12')
            ->set('serviceFeeRate', '1.5')
            ->set('platformFeeFlat', '1000')
            ->set('minOrderAmount', '15000')
            ->call('saveTariffs')
            ->assertHasNoErrors()
            ->set('categoryName', 'Perlengkapan Taktis')
            ->call('createCategory')
            ->assertHasNoErrors();

        // Hapus seluruh cache untuk membuktikan tarif dibaca ulang dari tabel `global_settings` MariaDB
        Cache::flush();

        $current = app(NationalTariffService::class)->current();
        $this->assertSame(12.0, $current['ppn_rate']);
        $this->assertSame(1.5, $current['service_fee_rate']);
        $this->assertSame(1000, $current['platform_fee_flat']);
        $this->assertSame(15000, $current['min_order_amount']);

        // Kategori global baru tercatat dengan koperasi_id = NULL
        $this->assertTrue(
            Category::query()->whereNull('koperasi_id')->where('name', 'Perlengkapan Taktis')->exists(),
        );

        // Penjagaan batas wewenang: GlobalCategoryService menolak perubahan kategori lokal milik koperasi
        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Lokal Cat', 'address' => 'Jl. Uji No. 9'],
            adminData: ['name' => 'Admin Cat', 'email' => 'admin.cat@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        $localCategory = new Category;
        $localCategory->forceFill([
            'koperasi_id' => $created['koperasi']->id,
            'name' => 'Kantin Satuan',
            'slug' => 'kantin-satuan',
            'is_active' => true,
        ])->save();

        $this->expectException(InvalidArgumentException::class);
        app(GlobalCategoryService::class)->update($localCategory, ['name' => 'Diubah Pusat', 'is_active' => true], $this->superAdmin);
    }

    public function test_national_report_viewer_exports_csv_and_records_audit_log(): void
    {
        app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Ekspor CSV', 'address' => 'Jl. Ekspor No. 1'],
            adminData: ['name' => 'Admin Ekspor', 'email' => 'admin.ekspor@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        Livewire::actingAs($this->superAdmin, 'web')
            ->test('pusat::national-report-viewer')
            ->assertSee('Primkopad Ekspor CSV')
            ->call('exportCsv')
            ->assertFileDownloaded();

        $this->assertTrue(AuditLog::query()->where('action', 'national_report_exported_csv')->exists());
    }
}
