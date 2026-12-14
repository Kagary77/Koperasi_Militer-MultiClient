<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * ============================================================================
 * MODEL PELANGGAN / ANGGOTA (app/Models/Customer.php)
 * ============================================================================
 * Fungsi:
 *   Entitas autentikasi khusus guard `customer` (terpisah dari staf internal `web`).
 *   Mengimplementasikan `MustVerifyEmail` untuk verifikasi akun berbasis Email
 *   dan trait `Notifiable` untuk menerima notifikasi Email (SMTP) & database.
 *
 * Korelasi:
 *   - Tabel DB   : `customers` (Migrasi 1).
 *   - Guard Auth : `customer` pada config/auth.php.
 *   - Notifikasi : Menerima Email verifikasi, perubahan status pesanan, tanggapan
 *                  pengaduan, dan peringatan item keranjang habis (Tahap R4).
 * ============================================================================
 */
class Customer extends Authenticatable implements MustVerifyEmail
{
    use Notifiable, SoftDeletes;

    /**
     * Atribut yang diizinkan untuk registrasi mandiri dan pembaruan profil pelanggan.
     * Status sensitif (`is_active`, `email_verified_at`) tetap dilindungi dari mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * Helper ringkas untuk mengecek apakah surel pelanggan telah terverifikasi.
     */
    public function isVerified(): bool
    {
        return $this->hasVerifiedEmail();
    }

    // ------------------------------------------------------------------------
    // Relasi Eloquent
    // ------------------------------------------------------------------------

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }
}