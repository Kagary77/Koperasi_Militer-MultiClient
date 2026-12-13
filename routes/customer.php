<?php

use App\Models\Koperasi;
use App\Models\Order;
use App\Modules\Ordering\Http\Controllers\CustomerAuthController;
use App\Modules\Ordering\Http\Controllers\CustomerPortalController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CustomerPortalController::class, 'landing'])->name('landing');

Route::middleware('guest:anggota')->group(function () {
    Route::get('/customer/login', [CustomerAuthController::class, 'showLogin'])->name('login');
    Route::post('/customer/login', [CustomerAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    Route::get('/customer/register', [CustomerAuthController::class, 'showRegister'])->name('register');
    Route::post('/customer/register', [CustomerAuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register.store');
});

Route::get('/k/{koperasi:slug}', function (Koperasi $koperasi) {
    abort_unless($koperasi->status === 'active', 404);

    return view('ordering::customer.catalog', ['koperasi' => $koperasi]);
})->name('catalog.index');

Route::middleware('auth.anggota')->group(function () {
    Route::post('/customer/logout', [CustomerAuthController::class, 'logout'])->name('logout');

    Route::get('/notifications', [CustomerPortalController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/read-all', [CustomerPortalController::class, 'markAllNotificationsRead'])->name('notifications.read-all');

    Route::get('/cart', function () {
        return view('ordering::customer.cart');
    })->name('cart.index');

    Route::get('/checkout', function () {
        return view('ordering::customer.checkout');
    })->name('checkout.show');

    Route::get('/orders', function () {
        return view('ordering::customer.orders');
    })->name('orders.index');

    Route::get('/orders/{order}/qris', function (Order $order) {
        return view('ordering::customer.qris-payment', ['order' => $order]);
    })->name('orders.qris');

    Route::get('/complaints', function () {
        return view('ordering::customer.complaints', ['orderId' => request()->integer('order') ?: null]);
    })->name('complaints.index');
});
