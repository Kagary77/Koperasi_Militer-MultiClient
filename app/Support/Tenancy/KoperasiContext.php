<?php

namespace App\Support\Tenancy;

use App\Models\Koperasi;
use RuntimeException;

/**
 * ============================================================================
 * PENYIMPAN KONTEKS TENANT AKTIF (app/Support/Tenancy/KoperasiContext.php)
 * ============================================================================
 * Fungsi:
 *   Singleton per-siklus permintaan HTTP yang menyimpan entitas `Koperasi`
 *   yang sedang diakses pada Portal Koperasi (`/koperasi/{koperasi:slug}/...`).
 *
 * Alur Kerja:
 *   1. Diisi oleh middleware `SetKoperasiContext` (untuk rute HTTP) atau metode
 *      `booted()` pada komponen Livewire Portal Koperasi (untuk AJAX Livewire).
 *   2. Dibaca otomatis oleh Global Scope pada trait `BelongsToKoperasi` agar
 *      setiap query model (`Product`, `Order`, `Sale`, `Complaint`, `CashierShift`,
 *      dll.) otomatis menambahkan `WHERE koperasi_id = <tenant_aktif>`.
 *   3. Dibersihkan pada blok `finally` di `SetKoperasiContext` agar konteks
 *      tenant tidak bocor antar request (penting untuk PHPUnit & Laravel Octane).
 *
 * Korelasi:
 *   - Di-bind singleton : `App\Providers\AppServiceProvider`.
 *   - Diisi oleh        : `App\Http\Middleware\SetKoperasiContext` & Livewire `booted()`.
 *   - Dikonsumsi oleh   : `App\Models\Concerns\BelongsToKoperasi` & seluruh modul Koperasi.
 * ============================================================================
 */
final class KoperasiContext
{
    private ?Koperasi $koperasi = null;

    /**
     * Menetapkan tenant koperasi aktif untuk permintaan saat ini.
     */
    public function set(Koperasi $koperasi): void
    {
        $this->koperasi = $koperasi;
    }

    /**
     * Mengosongkan konteks tenant setelah permintaan selesai diproses.
     */
    public function clear(): void
    {
        $this->koperasi = null;
    }

    /**
     * Mengecek apakah konteks tenant koperasi sedang terisi.
     */
    public function has(): bool
    {
        return $this->koperasi !== null;
    }

    /**
     * Mengembalikan model Koperasi aktif atau melempar exception jika belum diinisialisasi.
     */
    public function koperasi(): Koperasi
    {
        return $this->koperasi ?? throw new RuntimeException('KoperasiContext belum diisi.');
    }

    /**
     * Mengembalikan ID tenant koperasi aktif (wajib sudah terisi).
     */
    public function id(): int
    {
        return (int) $this->koperasi()->id;
    }

    /**
     * Mengembalikan ID tenant koperasi aktif atau null (dipakai aman oleh Global Scope).
     */
    public function idOrNull(): ?int
    {
        return $this->koperasi !== null ? (int) $this->koperasi->id : null;
    }
}
