<?php

/**
 * ============================================================================
 * RUTE INTI PORTAL PELANGGAN (routes/customer.php)
 * ============================================================================
 * Fungsi:
 *   Mendefinisikan rute beranda pilih koperasi, autentikasi Email pelanggan
 *   (guard `customer`), verifikasi surel, lupa/reset kata sandi, profil akun,
 *   serta kotak masuk notifikasi in-app.
 *
 * Korelasi:
 *   - Dimuat oleh `App\Support\Routing\PortalRoutes::customer()` di bootstrap/app.php
 *     dengan middleware `web` dan prefix nama rute otomatis `customer.`.
 *   - Rute fitur katalog & transaksi pelanggan akan ditambahkan secara modular pada
 *     `app/Modules/Catalog/routes/customer.php` (Tahap P2) dan
 *     `app/Modules/Ordering/routes/customer.php` (Tahap P2–P4).
 * ============================================================================
 */

use App\Http\Controllers\Customer\CustomerAccountController;
use App\Http\Controllers\Customer\CustomerAuthController;
use App\Http\Controllers\Customer\CustomerLandingController;
use Illuminate\Support\Facades\Route;

// 1. Beranda Publik: Pemilihan Unit Koperasi Aktif (UC-01)
Route::get('/', CustomerLandingController::class)->name('landing');

// 2. Autentikasi Tamu Pelanggan (Login, Registrasi, Lupa & Reset Kata Sandi)
Route::prefix('pelanggan')->middleware('customer.guest')->group(function (): void {
    Route::get('/masuk', [CustomerAuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [CustomerAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.store');

    Route::get('/daftar', [CustomerAuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [CustomerAuthController::class, 'register'])
        ->middleware('throttle:6,1')
        ->name('register.store');

    Route::get('/lupa-sandi', [CustomerAuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/lupa-sandi', [CustomerAuthController::class, 'sendResetLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/reset-sandi/{token}', [CustomerAuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-sandi', [CustomerAuthController::class, 'resetPassword'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

// 3. Area Akun Pelanggan Terautentikasi (guard: customer)
Route::prefix('pelanggan')->middleware('customer.auth')->group(function (): void {
    Route::post('/keluar', [CustomerAuthController::class, 'logout'])->name('logout');

    // Verifikasi Alamat Surel (SMTP Signed URL)
    Route::get('/verifikasi-surel', [CustomerAuthController::class, 'showVerificationNotice'])
        ->name('verification.notice');
    Route::get('/verifikasi-surel/{id}/{hash}', [CustomerAuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/verifikasi-surel/kirim-ulang', [CustomerAuthController::class, 'resendVerificationEmail'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // Profil & Pengaturan Keamanan Akun Pelanggan
    Route::get('/profil', [CustomerAccountController::class, 'editProfile'])->name('profile.edit');
    Route::put('/profil', [CustomerAccountController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profil/sandi', [CustomerAccountController::class, 'updatePassword'])->name('profile.password');

    // Kotak Masuk Notifikasi In-App
    Route::get('/notifikasi', [CustomerAccountController::class, 'notifications'])->name('notifications.index');
    Route::post('/notifikasi/{notificationId}/baca', [CustomerAccountController::class, 'markNotificationRead'])
        ->name('notifications.read');
    Route::post('/notifikasi/baca-semua', [CustomerAccountController::class, 'markAllNotificationsRead'])
        ->name('notifications.read-all');
});
