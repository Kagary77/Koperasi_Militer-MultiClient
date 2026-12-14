<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * ============================================================================
 * SEEDER AKUN SUPER ADMIN PUSAT (database/seeders/SuperAdminSeeder.php)
 * ============================================================================
 * Fungsi:
 *   Memastikan akun bootstrap Super Admin Pusat (`role = 'super_admin'`,
 *   `koperasi_id = NULL`) tersedia secara idempoten untuk login perdana ke
 *   Portal Pusat dan mendaftarkan unit koperasi nyata.
 *
 * Korelasi:
 *   - Kredensial dibaca dari config/koperasi.php (SUPER_ADMIN_NAME,
 *     SUPER_ADMIN_EMAIL, SUPER_ADMIN_PASSWORD di berkas .env).
 * ============================================================================
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) config('koperasi.super_admin.email')));
        $name = trim((string) config('koperasi.super_admin.name'));
        $password = (string) config('koperasi.super_admin.password');

        $user = User::withTrashed()->where('email', $email)->first() ?? new User;

        $user->forceFill([
            'koperasi_id' => null,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => now(),
            'deleted_at' => null,
        ])->save();
    }
}
