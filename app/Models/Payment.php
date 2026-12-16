<?php

namespace App\Models;

use App\Models\Concerns\BelongsToKoperasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ============================================================================
 * MODEL TAGIHAN PEMBAYARAN QRIS (app/Models/Payment.php)
 * ============================================================================
 * Fungsi:
 *   Merepresentasikan satu transaksi pembayaran QRIS (baik untuk pesanan online
 *   `order_id` maupun transaksi kasir `sale_id` sesuai constraint XOR database)
 *   yang terhubung dengan penyedia Xendit.
 *
 * Korelasi:
 *   - Tabel DB   : `payments` (Migrasi 4) dengan isolasi tenant via BelongsToKoperasi.
 *   - Service    : Dibuat oleh `Payments\Services\PaymentService` melalui `XenditQrisGateway`,
 *                  diselesaikan oleh `Payments\Services\PaymentWebhookService`, dan
 *                  dibatalkan otomatis oleh command `payments:expire-pending`.
 * ============================================================================
 */
class Payment extends Model
{
    use BelongsToKoperasi;

    /**
     * Mass assignment ditutup penuh agar seluruh perubahan status pembayaran
     * hanya dapat diproses melalui PaymentService & PaymentWebhookService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expired_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function isSettled(): bool
    {
        return $this->status === 'settled';
    }

    public function isPending(): bool
    {
        return in_array($this->status, ['created', 'pending'], true);
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired'
            || ($this->isPending() && $this->expired_at !== null && $this->expired_at->isPast());
    }

    // ------------------------------------------------------------------------
    // Relasi Eloquent
    // ------------------------------------------------------------------------

    public function koperasi(): BelongsTo
    {
        return $this->belongsTo(Koperasi::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
