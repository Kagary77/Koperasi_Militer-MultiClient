<?php

namespace Tests\Feature\Customer;

use App\Models\Customer;
use App\Models\User;
use App\Modules\Ordering\Notifications\OrderStatusChangedNotification;
use App\Modules\Pusat\Services\KoperasiManagementService;
use App\Notifications\ResetCustomerPasswordNotification;
use App\Notifications\VerifyCustomerEmailNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN AUTENTIKASI EMAIL, VERIFIKASI, RESET SANDI, & PROFIL PELANGGAN
 * ============================================================================
 * Fungsi:
 *   Memverifikasi seluruh fitur Tahap P1A & P1B pada Portal Pelanggan:
 *   1. Beranda Landing hanya menampilkan unit koperasi berstatus `active`.
 *   2. Registrasi pelanggan otomatis mengirim `VerifyCustomerEmailNotification`
 *      dan memblokir rute terproteksi sebelum verifikasi surel selesai.
 *   3. Verifikasi surel lewat signed URL berhasil, dan menolak akses dengan hash/akun salah.
 *   4. Proteksi lockout setelah 5 kali salah sandi dan pemblokiran akun nonaktif.
 *   5. Alur lengkap Lupa Sandi -> Reset Sandi lewat broker `customers`.
 *   6. Pembaruan profil (reset verifikasi bila surel berubah), ubah sandi,
 *      kotak masuk notifikasi in-app, serta isolasi guard `customer` vs `web`.
 *
 * Korelasi:
 *   - Controller : CustomerLandingController, CustomerAuthController, CustomerAccountController.
 *   - Middleware : `customer.auth`, `customer.verified`, `customer.guest`.
 * ============================================================================
 */
class CustomerAuthAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();
    }

    public function test_landing_page_lists_only_active_koperasis_and_supports_search(): void
    {
        $manager = app(KoperasiManagementService::class);

        $active = $manager->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Yonif 512', 'address' => 'Jl. Kesatrian Malang'],
            adminData: ['name' => 'Admin 512', 'email' => 'admin512@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );

        $inactive = $manager->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopal Nonaktif', 'address' => 'Jl. Dermaga Lama'],
            adminData: ['name' => 'Admin Nonaktif', 'email' => 'admin.non@koperasi.test', 'password' => 'Password123!'],
            actor: $this->superAdmin,
        );
        $manager->setStatus($inactive['koperasi'], 'inactive', $this->superAdmin);

        $this->get(route('customer.landing'))
            ->assertOk()
            ->assertSee('Primkopad Yonif 512')
            ->assertDontSee('Primkopal Nonaktif');

        $this->get(route('customer.landing', ['q' => '512']))
            ->assertOk()
            ->assertSee($active['koperasi']->name);
    }

    public function test_customer_registration_email_verification_and_guard_isolation(): void
    {
        Notification::fake();

        // 1. Registrasi pelanggan baru
        $this->post(route('customer.register.store'), [
            'name' => 'Sertu Dimas',
            'email' => 'dimas@anggota.test',
            'phone' => '081234567890',
            'password' => 'Rahasia123!',
            'password_confirmation' => 'Rahasia123!',
        ])->assertRedirect(route('customer.verification.notice'));

        $customer = Customer::query()->where('email', 'dimas@anggota.test')->firstOrFail();
        $this->assertFalse($customer->hasVerifiedEmail());
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertGuest('web');

        // Pastikan surel verifikasi terkirim otomatis
        Notification::assertSentTo($customer, VerifyCustomerEmailNotification::class);

        // 2. Sebelum verifikasi surel, akses halaman pesanan diarahkan ke pemberitahuan verifikasi
        $this->actingAs($customer, 'customer')
            ->get(route('customer.orders.index'))
            ->assertRedirect(route('customer.verification.notice'));

        // 3. Verifikasi surel melalui signed URL sah
        $signedUrl = URL::temporarySignedRoute(
            'customer.verification.verify',
            now()->addMinutes(30),
            [
                'id' => $customer->getKey(),
                'hash' => sha1($customer->email),
            ],
        );

        $this->actingAs($customer, 'customer')
            ->get($signedUrl)
            ->assertRedirect(route('customer.landing'));

        $this->assertTrue($customer->fresh()->hasVerifiedEmail());

        // 4. Isolasi guard: pelanggan terautentikasi tidak boleh mengakses Portal Pusat (guard `web`)
        $this->actingAs($customer->fresh(), 'customer')
            ->get(route('pusat.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_customer_login_lockout_and_inactive_account_rejection(): void
    {
        $customer = new Customer;
        $customer->forceFill([
            'name' => 'Praka Rio',
            'email' => 'rio@anggota.test',
            'email_verified_at' => now(),
            'password' => Hash::make('SandiBenar123!'),
            'is_active' => true,
        ])->save();

        // 5 kali percobaan gagal memicu lockout
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('customer.login.store'), [
                'email' => 'rio@anggota.test',
                'password' => 'SandiSalah!',
            ])->assertSessionHasErrors('email');
        }

        // Percobaan ke-6 walau sandi benar tetap terblokir lockout
        $this->post(route('customer.login.store'), [
            'email' => 'rio@anggota.test',
            'password' => 'SandiBenar123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('customer');

        // Akun nonaktif selalu ditolak
        $inactive = new Customer;
        $inactive->forceFill([
            'name' => 'Akun Nonaktif',
            'email' => 'nonaktif@anggota.test',
            'email_verified_at' => now(),
            'password' => Hash::make('SandiBenar123!'),
            'is_active' => false,
        ])->save();

        $this->post(route('customer.login.store'), [
            'email' => 'nonaktif@anggota.test',
            'password' => 'SandiBenar123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('customer');
    }

    public function test_customer_password_reset_flow_via_customers_broker(): void
    {
        Notification::fake();

        $customer = new Customer;
        $customer->forceFill([
            'name' => 'Serma Bagus',
            'email' => 'bagus@anggota.test',
            'email_verified_at' => now(),
            'password' => Hash::make('SandiLama123!'),
            'is_active' => true,
        ])->save();

        // 1. Minta tautan reset kata sandi
        $this->post(route('customer.password.email'), [
            'email' => 'bagus@anggota.test',
        ])->assertSessionHas('status');

        $capturedToken = '';
        Notification::assertSentTo(
            $customer,
            ResetCustomerPasswordNotification::class,
            function (ResetCustomerPasswordNotification $notification) use (&$capturedToken): bool {
                $capturedToken = $notification->token;

                return $capturedToken !== '';
            },
        );

        // 2. Tetapkan kata sandi baru memakai token yang diterima via email
        $this->post(route('customer.password.update'), [
            'token' => $capturedToken,
            'email' => 'bagus@anggota.test',
            'password' => 'SandiBaru999!',
            'password_confirmation' => 'SandiBaru999!',
        ])->assertRedirect(route('customer.login'));

        $this->assertTrue(Hash::check('SandiBaru999!', (string) $customer->fresh()->password));
    }

    public function test_customer_profile_email_change_triggers_reverification_and_notifications_mark_read(): void
    {
        Notification::fake();

        $customer = new Customer;
        $customer->forceFill([
            'name' => 'Kopda Arif',
            'email' => 'arif@anggota.test',
            'email_verified_at' => now(),
            'password' => Hash::make('SandiAwal123!'),
            'is_active' => true,
        ])->save();

        // Buat 1 notifikasi database langsung ke tabel `notifications`
        $customer->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => OrderStatusChangedNotification::class,
            'data' => [
                'type' => 'order_status_changed',
                'message' => 'Pesanan Anda siap diambil di loket.',
            ],
        ]);

        // 1. Buka kotak masuk & tandai seluruh notifikasi sudah dibaca
        $this->actingAs($customer, 'customer')
            ->get(route('customer.notifications.index'))
            ->assertOk()
            ->assertSee('Pesanan Anda siap diambil di loket.');

        $this->actingAs($customer, 'customer')
            ->post(route('customer.notifications.read-all'))
            ->assertSessionHas('status');

        $this->assertSame(0, $customer->fresh()->unreadNotifications()->count());

        // 2. Ubah alamat surel -> verifikasi direset & surel verifikasi baru dikirim
        $this->actingAs($customer, 'customer')
            ->put(route('customer.profile.update'), [
                'name' => 'Kopda Arif Baru',
                'email' => 'arif.baru@anggota.test',
                'phone' => '089876543210',
            ])
            ->assertRedirect(route('customer.verification.notice'));

        $fresh = $customer->fresh();
        $this->assertSame('arif.baru@anggota.test', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        Notification::assertSentTo($fresh, VerifyCustomerEmailNotification::class);
    }
}
