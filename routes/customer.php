<?php

use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Modules\Ordering\Http\Controllers\CustomerAuthController;
use App\Modules\Ordering\Http\Controllers\CustomerPortalController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [CustomerPortalController::class, 'landing'])->name('landing');

Route::get('/k/{koperasi:slug}', function (Koperasi $koperasi) {
    abort_unless($koperasi->status === 'active', 404);

    return view('ordering::customer.catalog', ['koperasi' => $koperasi]);
})->name('catalog.index');

Route::middleware('guest:customer')->group(function (): void {
    Route::get('/anggota/masuk', [CustomerAuthController::class, 'showLogin'])->name('login');
    Route::post('/anggota/masuk', [CustomerAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    Route::get('/anggota/daftar', [CustomerAuthController::class, 'showRegister'])->name('register');
    Route::post('/anggota/daftar', [CustomerAuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register.store');
});

Route::middleware('auth:customer')->group(function (): void {
    Route::post('/anggota/keluar', [CustomerAuthController::class, 'logout'])->name('logout');

    Route::get('/anggota/keranjang', fn () => view('ordering::customer.cart'))
        ->name('cart.index');

    Route::get('/anggota/checkout', fn () => view('ordering::customer.checkout'))
        ->name('checkout.show');

    Route::get('/anggota/pesanan', fn () => view('ordering::customer.orders'))
        ->name('orders.index');

    Route::get('/anggota/pesanan/{order}/bayar-qris', function (int $order) {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $record = Order::query()
            ->withoutGlobalScope('koperasi')
            ->where('customer_id', $customer->id)
            ->findOrFail($order);

        return view('ordering::customer.qris-payment', ['order' => $record]);
    })->name('orders.qris');

    Route::get('/anggota/pengaduan', function (Request $request) {
        $orderId = $request->filled('order_id') ? (int) $request->query('order_id') : null;

        return view('ordering::customer.complaints', ['orderId' => $orderId]);
    })->name('complaints.index');

    Route::get('/anggota/notifikasi', [CustomerPortalController::class, 'notifications'])
        ->name('notifications');
    Route::post('/anggota/notifikasi/baca-semua', [CustomerPortalController::class, 'markAllNotificationsRead'])
        ->name('notifications.read-all');
});
