<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ============================================================================
 * MODEL LOG WEBHOOK PEMBAYARAN (app/Models/PaymentEvent.php)
 * ============================================================================
 * Fungsi:
 *   Menyimpan setiap payload webhook yang diterima dari Xendit secara immutable.
 *   Kolom unik `provider_event_id` menjadi benteng idempotensi agar webhook yang
 *   dikirim ulang (retry) oleh Xendit tidak pernah memproses pelunasan dua kali.
 *
 * Korelasi:
 *   - Tabel DB : `payment_events` (Migrasi 4).
 *   - Ditulis oleh `Payments\Services\PaymentWebhookService`.
 * ============================================================================
 */
class PaymentEvent extends Model
{
    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'signature_valid' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
