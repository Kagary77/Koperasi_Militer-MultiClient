<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ============================================================================
 * MODEL TENANT KOPERASI (app/Models/Koperasi.php)
 * ============================================================================
 * Fungsi:
 *   Merepresentasikan satu unit koperasi militer (tenant) sebagai batas utama
 *   isolasi data (`koperasi_id`) di seluruh aplikasi.
 *
 * Korelasi:
 *   - Tabel DB       : `koperasis` (Migrasi 1).
 *   - Route Binding  : Menggunakan `slug` (/k/{koperasi:slug}/...) via SetKoperasiContext.
 *   - Keamanan       : Kolom `gateway_merchant_id` & `gateway_credentials` selalu
 *                      terenkripsi di database dan disembunyikan dari serialisasi array/JSON.
 *   - Modul terkait  : Dikelola oleh `Pusat\Services\KoperasiManagementService` dan
 *                      dibaca oleh `Payments\Gateways\XenditQrisGateway`.
 * ============================================================================
 */
class Koperasi extends Model
{
    use SoftDeletes;

    /**
     * Mass assignment ditutup penuh; seluruh penulisan wajib lewat Service menggunakan forceFill().
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * Kredensial gateway tidak boleh pernah bocor saat model diserialisasi ke JSON/Livewire.
     *
     * @var list<string>
     */
    protected $hidden = [
        'gateway_merchant_id',
        'gateway_credentials',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway_merchant_id' => 'encrypted',
            'gateway_credentials' => 'encrypted:array',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Kunci resolusi rute URL default menggunakan `slug` (contoh: /k/primkopad-yonif-501).
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Mengecek apakah unit koperasi ini memakai override kredensial Xendit sendiri
     * atau mengikuti akun Xendit Sandbox terpusat dari .env.
     */
    public function usesCustomXendit(): bool
    {
        $creds = is_array($this->gateway_credentials) ? $this->gateway_credentials : [];

        return ! empty($creds['xendit_secret_key']);
    }

    // ------------------------------------------------------------------------
    // Relasi Eloquent Lintas Modul
    // ------------------------------------------------------------------------

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function reportSnapshots(): HasMany
    {
        return $this->hasMany(ReportSnapshot::class);
    }
}
