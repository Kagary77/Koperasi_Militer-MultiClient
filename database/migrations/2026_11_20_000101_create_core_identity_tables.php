<?php

/**
 * ============================================================================
 * MIGRASI 1 — IDENTITAS INTI, TENANT KOPERASI, PELANGGAN, & PENGATURAN GLOBAL
 * ============================================================================
 * Fungsi:
 *   Membangun tabel fondasi multi-tenant aplikasi:
 *   1. `koperasis`       : Data master setiap unit koperasi (tenant) beserta
 *                          override kredensial Xendit opsional (terenkripsi).
 *   2. `users` (alter)   : Menambahkan kepemilikan tenant (`koperasi_id`), peran
 *                          internal (`super_admin`, `admin_koperasi`, `kasir`),
 *                          status aktif, MFA, dan soft delete.
 *   3. `customers`       : Akun anggota/pelanggan berbasis autentikasi Email
 *                          (`email_verified_at`) dengan nomor telepon opsional.
 *   4. `global_settings` : Penyimpanan konfigurasi kebijakan nasional (JSON).
 *
 * Korelasi:
 *   - Direferensikan oleh seluruh migrasi modul Catalog, Ordering, Pos, Payments,
 *     dan Reporting melalui foreign key `koperasi_id`, `user_id`, dan `customer_id`.
 *   - Tabel `users`, `passkeys`, dan kolom `two_factor_*` telah dibuat oleh
 *     migrasi bawaan starter kit sebelum berkas ini dijalankan.
 * ============================================================================
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tabel Tenant Unit Koperasi (dikelola Super Admin via Modul Pusat)
        Schema::create('koperasis', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->text('address');
            $table->string('phone', 25)->nullable();
            $table->string('email', 150)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->time('open_time')->default('08:00:00');
            $table->time('close_time')->default('17:00:00');
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_account_number', 50)->nullable();

            // Opsional: jika NULL, pembayaran QRIS otomatis memakai akun Xendit Sandbox terpusat (.env)
            $table->text('gateway_merchant_id')->nullable(); // encrypted cast pada model Koperasi
            $table->text('gateway_credentials')->nullable(); // encrypted:array cast (xendit_secret_key, xendit_webhook_token)

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });

        // 2. Perluasan Tabel Users Internal (Super Admin Pusat, Admin Koperasi, Kasir)
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('koperasi_id')
                ->nullable() // NULL khusus untuk peran super_admin
                ->after('id')
                ->constrained('koperasis')
                ->restrictOnDelete();
            $table->enum('role', ['super_admin', 'admin_koperasi', 'kasir'])
                ->default('kasir')
                ->after('password');
            $table->boolean('is_active')
                ->default(true)
                ->after('role');
            $table->text('mfa_secret')
                ->nullable()
                ->after('is_active');
            $table->softDeletes();

            $table->index(['koperasi_id', 'role', 'is_active']);
        });

        // 3. Tabel Pelanggan / Anggota (Autentikasi & Verifikasi Berbasis Email)
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 150)->unique();
            $table->timestamp('email_verified_at')->nullable(); // standar MustVerifyEmail Laravel
            $table->string('phone', 25)->nullable()->unique(); // opsional, bukan dependensi WhatsApp
            $table->string('password', 255);
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'email_verified_at']);
        });

        // 4. Tabel Pengaturan Nasional Persisten (dikonsumsi NationalTariffService)
        Schema::create('global_settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_settings');
        Schema::dropIfExists('customers');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['koperasi_id']);
            $table->dropIndex(['koperasi_id', 'role', 'is_active']);
            $table->dropColumn(['koperasi_id', 'role', 'is_active', 'mfa_secret', 'deleted_at']);
        });

        Schema::dropIfExists('koperasis');
    }
};
