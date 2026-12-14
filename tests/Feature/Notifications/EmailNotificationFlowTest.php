<?php

namespace Tests\Feature\Notifications;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Catalog\Notifications\CartItemRemovedNotification;
use App\Modules\Catalog\Services\CartInvalidationService;
use App\Modules\Ordering\Notifications\ComplaintRespondedNotification;
use App\Modules\Ordering\Notifications\OrderStatusChangedNotification;
use App\Modules\Ordering\Services\ComplaintService;
use App\Modules\Ordering\Services\KoperasiOrderService;
use App\Modules\Pusat\Services\KoperasiManagementService;
use App\Notifications\VerifyCustomerEmailNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ============================================================================
 * PENGUJIAN ALUR NOTIFIKASI & VERIFIKASI EMAIL (SMTP + DATABASE)
 * ============================================================================
 * Fungsi:
 *   Memastikan seluruh alur pemberitahuan pelanggan pasca Tahap R4 telah
 *   berpindah 100% dari WhatsApp ke kanal Email (`mail`) + in-app (`database`):
 *   1. Verifikasi akun pelanggan via `VerifyCustomerEmailNotification`.
 *   2. Penghapusan item keranjang otomatis via `CartItemRemovedNotification`.
 *   3. Perubahan status & pembatalan pesanan online via `OrderStatusChangedNotification`.
 *   4. Tanggapan pengaduan admin via `ComplaintRespondedNotification`.
 *
 * Korelasi:
 *   - Model   : Customer (MustVerifyEmail + Notifiable).
 *   - Service : CartInvalidationService, KoperasiOrderService, ComplaintService.
 * ============================================================================
 */
class EmailNotificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private Koperasi $koperasi;

    private User $admin;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $superAdmin = User::query()->where('role', 'super_admin')->firstOrFail();

        $created = app(KoperasiManagementService::class)->createWithInitialAdmin(
            koperasiData: ['name' => 'Primkopad Email Test', 'address' => 'Jl. Surel No. 1'],
            adminData: ['name' => 'Admin Surel', 'email' => 'admin.surel@koperasi.test', 'password' => 'Password123!'],
            actor: $superAdmin,
        );

        $this->koperasi = $created['koperasi'];
        $this->admin = $created['admin'];

        // Pelanggan tanpa nomor telepon sekalipun tetap menerima seluruh notifikasi lewat Email
        $this->customer = new Customer;
        $this->customer->forceFill([
            'name' => 'Serka Rahmat',
            'email' => 'rahmat@anggota.test',
            'email_verified_at' => null,
            'phone' => null,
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
            'name' => 'Gula Pasir 1kg',
            'slug' => 'gula-pasir-1kg',
            'price' => 18000,
            'cost_price' => 15000,
            'stock' => 10,
            'is_available' => true,
        ])->save();
    }

    public function test_customer_email_verification_notification_sends_indonesian_mail(): void
    {
        Notification::fake();

        $this->customer->sendEmailVerificationNotification();

        Notification::assertSentTo(
            $this->customer,
            VerifyCustomerEmailNotification::class,
            function (VerifyCustomerEmailNotification $notification): bool {
                $mail = $notification->toMail($this->customer);

                return str_contains((string) $mail->subject, 'Verifikasi Alamat Surel')
                    && $mail->actionUrl !== '';
            },
        );
    }

    public function test_cart_invalidation_sends_database_and_mail_notification(): void
    {
        Notification::fake();

        $cartItem = new CartItem;
        $cartItem->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'customer_id' => $this->customer->id,
            'product_id' => $this->product->id,
            'quantity' => 2,
        ])->save();

        $removed = app(CartInvalidationService::class)->invalidateForProduct($this->product, 'stok produk habis');

        $this->assertSame(1, $removed);
        $this->assertSame(0, CartItem::query()->withoutGlobalScope('koperasi')->count());

        Notification::assertSentTo(
            $this->customer,
            CartItemRemovedNotification::class,
            function (CartItemRemovedNotification $notification, array $channels): bool {
                return in_array('database', $channels, true)
                    && in_array('mail', $channels, true)
                    && $notification->productName === 'Gula Pasir 1kg';
            },
        );
    }

    public function test_order_status_advance_and_admin_cancellation_send_email_and_restore_stock(): void
    {
        Notification::fake();

        $order = new Order;
        $order->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'customer_id' => $this->customer->id,
            'order_number' => 'ORD-MAIL-001',
            'status' => 'paid',
            'total_amount' => 36000,
        ])->save();

        $orderItem = new OrderItem;
        $orderItem->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'price_snapshot' => 18000,
            'quantity' => 2,
            'subtotal' => 36000,
        ])->save();

        $orderService = app(KoperasiOrderService::class);

        // 1. Majukan status paid -> processing
        $orderService->advanceStatus($this->koperasi, $order, $this->admin, 'processing');

        Notification::assertSentTo(
            $this->customer,
            OrderStatusChangedNotification::class,
            fn (OrderStatusChangedNotification $n, array $channels): bool => $n->status === 'processing'
                && in_array('mail', $channels, true)
                && in_array('database', $channels, true),
        );

        // 2. Batalkan pesanan oleh Admin -> stok kembali +2 dan kirim surel SOP Refund
        $orderService->cancelByAdmin($this->koperasi, $order->fresh(), $this->admin, 'Barang rusak di gudang');
        $this->assertSame(12, (int) $this->product->fresh()->stock);

        Notification::assertSentTo(
            $this->customer,
            OrderStatusChangedNotification::class,
            fn (OrderStatusChangedNotification $n, array $channels): bool => $n->status === 'cancelled'
                && str_contains($n->message, 'SOP Refund')
                && in_array('mail', $channels, true),
        );
    }

    public function test_complaint_response_sends_database_and_mail_notification(): void
    {
        Notification::fake();

        $complaint = new Complaint;
        $complaint->forceFill([
            'koperasi_id' => $this->koperasi->id,
            'customer_id' => $this->customer->id,
            'category' => 'service',
            'subject' => 'Antrean loket pengambilan',
            'description' => 'Mohon penambahan petugas loket saat jam istirahat.',
            'status' => 'open',
        ])->save();

        app(ComplaintService::class)->respond(
            koperasi: $this->koperasi,
            complaint: $complaint,
            admin: $this->admin,
            status: 'resolved',
            adminResponse: 'Terima kasih, kami telah menambah petugas pada jam 12.00-13.00 WIB.',
        );

        Notification::assertSentTo(
            $this->customer,
            ComplaintRespondedNotification::class,
            fn (ComplaintRespondedNotification $n, array $channels): bool => $n->status === 'resolved'
                && in_array('mail', $channels, true)
                && in_array('database', $channels, true),
        );
    }
}
