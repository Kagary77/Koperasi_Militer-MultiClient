<?php

namespace App\Modules\Pusat\Services;

use App\Models\Koperasi;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ============================================================================
 * LAYANAN MANAJEMEN UNIT KOPERASI (Modul Pusat)
 * ============================================================================
 * Fungsi:
 *   Mengelola siklus hidup tenant koperasi oleh Super Admin Pusat:
 *   1. Pendaftaran unit koperasi baru beserta akun Admin Koperasi perdana (atomik).
 *   2. Pembaruan profil, jam operasional, rekening settlement, serta override
 *      kredensial Xendit per koperasi (opsional — jika kosong memakai default .env).
 *   3. Penangguhan (inactive) dan pengaktifan kembali (active) unit koperasi.
 *
 * Korelasi:
 *   - Tabel DB: `koperasis`, `users`, `audit_logs`.
 *   - Model: App\Models\Koperasi (cast terenkripsi untuk kredensial), App\Models\User.
 *   - Layanan bersama: App\Services\Shared\AuditLogger untuk jejak audit lintas tenant.
 *   - Konsumen UI: Komponen Livewire `pusat::koperasi-manager`.
 *   - Integrasi Pembayaran: Nilai `gateway_credentials` dibaca oleh XenditQrisGateway
 *     sebagai override opsional atas konfigurasi default Xendit Sandbox di config/services.php.
 * ============================================================================
 */
final class KoperasiManagementService
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public function __construct(
        private AuditLogger $audit,
    ) {}

    /**
     * Mendaftarkan unit koperasi baru sekaligus akun Admin Koperasi perdana dalam 1 transaksi DB.
     *
     * @param  array{
     *     name: string,
     *     address: string,
     *     phone?: ?string,
     *     email?: ?string,
     *     open_time?: ?string,
     *     close_time?: ?string,
     *     bank_name?: ?string,
     *     bank_account_number?: ?string,
     *     gateway_merchant_id?: ?string,
     *     xendit_secret_key?: ?string,
     *     xendit_webhook_token?: ?string
     * }  $koperasiData
     * @param  array{name: string, email: string, password: string}  $adminData
     * @return array{koperasi: Koperasi, admin: User}
     */
    public function createWithInitialAdmin(array $koperasiData, array $adminData, User $actor): array
    {
        return DB::transaction(function () use ($koperasiData, $adminData, $actor): array {
            $slug = $this->generateUniqueSlug($koperasiData['name']);

            // Susun kredensial override Xendit hanya jika Super Admin mengisinya.
            // Jika bernilai null, XenditQrisGateway otomatis memakai akun Xendit Sandbox default di .env.
            $credentials = $this->extractXenditCredentials($koperasiData);

            // 1. Simpan entitas tenant Koperasi
            $koperasi = new Koperasi;
            $koperasi->forceFill([
                'name' => trim($koperasiData['name']),
                'slug' => $slug,
                'address' => trim($koperasiData['address']),
                'phone' => $this->nullableTrim($koperasiData['phone'] ?? null),
                'email' => $this->nullableEmail($koperasiData['email'] ?? null),
                'status' => self::STATUS_ACTIVE,
                'open_time' => $this->normalizeTime($koperasiData['open_time'] ?? null, '08:00:00'),
                'close_time' => $this->normalizeTime($koperasiData['close_time'] ?? null, '17:00:00'),
                'bank_name' => $this->nullableTrim($koperasiData['bank_name'] ?? null),
                'bank_account_number' => $this->nullableTrim($koperasiData['bank_account_number'] ?? null),
                'gateway_merchant_id' => $this->nullableTrim($koperasiData['gateway_merchant_id'] ?? null),
                'gateway_credentials' => $credentials !== [] ? $credentials : null,
            ])->save();

            // 2. Buat akun Admin Koperasi perdana yang langsung terikat pada koperasi_id baru
            $admin = new User;
            $admin->forceFill([
                'koperasi_id' => $koperasi->id,
                'name' => trim($adminData['name']),
                'email' => strtolower(trim($adminData['email'])),
                'email_verified_at' => now(),
                'password' => Hash::make($adminData['password']),
                'role' => 'admin_koperasi',
                'is_active' => true,
            ])->save();

            // 3. Catat jejak audit tanpa membocorkan nilai mentah kredensial/password
            $this->audit->record(
                action: 'koperasi_created',
                modelType: Koperasi::class,
                modelId: $koperasi->id,
                oldValues: null,
                newValues: [
                    'name' => $koperasi->name,
                    'slug' => $koperasi->slug,
                    'status' => $koperasi->status,
                    'uses_custom_xendit' => $credentials !== [],
                    'initial_admin_email' => $admin->email,
                ],
                koperasiId: (int) $koperasi->id,
                userId: (int) $actor->id,
                actorType: 'user',
            );

            return [
                'koperasi' => $koperasi,
                'admin' => $admin,
            ];
        });
    }

    /**
     * Memperbarui profil unit koperasi dan (opsional) override kredensial Xendit.
     *
     * @param  array{
     *     name: string,
     *     address: string,
     *     phone?: ?string,
     *     email?: ?string,
     *     open_time?: ?string,
     *     close_time?: ?string,
     *     bank_name?: ?string,
     *     bank_account_number?: ?string,
     *     gateway_merchant_id?: ?string,
     *     xendit_secret_key?: ?string,
     *     xendit_webhook_token?: ?string,
     *     reset_custom_gateway?: bool
     * }  $data
     */
    public function updateProfileAndGateway(Koperasi $koperasi, array $data, User $actor): Koperasi
    {
        return DB::transaction(function () use ($koperasi, $data, $actor): Koperasi {
            // Kunci baris koperasi agar pembaruan kredensial aman dari race condition
            $locked = Koperasi::query()->lockForUpdate()->findOrFail($koperasi->id);
            $existingCreds = is_array($locked->gateway_credentials) ? $locked->gateway_credentials : [];

            $oldValues = [
                'name' => $locked->name,
                'address' => $locked->address,
                'phone' => $locked->phone,
                'email' => $locked->email,
                'uses_custom_xendit' => $existingCreds !== [],
            ];

            // Jika opsi reset dicentang, hapus override agar kembali memakai Xendit Sandbox terpusat (.env)
            if (! empty($data['reset_custom_gateway'])) {
                $newCreds = null;
                $newMerchantId = null;
            } else {
                $merged = array_merge($existingCreds, $this->extractXenditCredentials($data));
                $newCreds = $merged !== [] ? $merged : null;
                $newMerchantId = $this->nullableTrim($data['gateway_merchant_id'] ?? null) ?? $locked->gateway_merchant_id;
            }

            $locked->forceFill([
                'name' => trim($data['name']),
                'address' => trim($data['address']),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'email' => $this->nullableEmail($data['email'] ?? null),
                'open_time' => $this->normalizeTime($data['open_time'] ?? null, (string) $locked->open_time),
                'close_time' => $this->normalizeTime($data['close_time'] ?? null, (string) $locked->close_time),
                'bank_name' => $this->nullableTrim($data['bank_name'] ?? null),
                'bank_account_number' => $this->nullableTrim($data['bank_account_number'] ?? null),
                'gateway_merchant_id' => $newMerchantId,
                'gateway_credentials' => $newCreds,
            ])->save();

            // Audit hanya menyimpan indikator boolean kredensial (tidak pernah log secret mentah)
            $this->audit->record(
                action: 'koperasi_updated',
                modelType: Koperasi::class,
                modelId: $locked->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $locked->name,
                    'address' => $locked->address,
                    'phone' => $locked->phone,
                    'email' => $locked->email,
                    'uses_custom_xendit' => is_array($newCreds) && $newCreds !== [],
                ],
                koperasiId: (int) $locked->id,
                userId: (int) $actor->id,
                actorType: 'user',
            );

            return $locked;
        });
    }

    /**
     * Mengubah status operasional unit koperasi ('active' <-> 'inactive').
     * Berdampak langsung pada middleware SetKoperasiContext & FortifyServiceProvider
     * (unit 'inactive' otomatis diblokir dari login & akses portal).
     */
    public function setStatus(Koperasi $koperasi, string $status, User $actor): Koperasi
    {
        if (! in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true)) {
            throw new InvalidArgumentException('Status koperasi harus bernilai active atau inactive.');
        }

        return DB::transaction(function () use ($koperasi, $status, $actor): Koperasi {
            $locked = Koperasi::query()->lockForUpdate()->findOrFail($koperasi->id);
            $oldStatus = (string) $locked->status;

            if ($oldStatus === $status) {
                return $locked;
            }

            $locked->forceFill(['status' => $status])->save();

            $this->audit->record(
                action: 'koperasi_status_changed',
                modelType: Koperasi::class,
                modelId: $locked->id,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $status],
                koperasiId: (int) $locked->id,
                userId: (int) $actor->id,
                actorType: 'user',
            );

            return $locked;
        });
    }

    /**
     * Mengekstrak pasangan kunci Xendit (secret_key & webhook_token) yang diisi secara opsional.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function extractXenditCredentials(array $data): array
    {
        $credentials = [];

        if (($secretKey = $this->nullableTrim($data['xendit_secret_key'] ?? null)) !== null) {
            $credentials['xendit_secret_key'] = $secretKey;
        }

        if (($webhookToken = $this->nullableTrim($data['xendit_webhook_token'] ?? null)) !== null) {
            $credentials['xendit_webhook_token'] = $webhookToken;
        }

        return $credentials;
    }

    /**
     * Membangkitkan slug URL unik untuk /k/{slug} dengan memeriksa juga baris soft-deleted.
     */
    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'koperasi';
        }

        $slug = $base;
        $counter = 2;

        while (Koperasi::query()->withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableEmail(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);

        return $trimmed !== null ? strtolower($trimmed) : null;
    }

    private function normalizeTime(mixed $value, string $fallback): string
    {
        $trimmed = $this->nullableTrim($value);
        if ($trimmed === null) {
            return $fallback;
        }

        return strlen($trimmed) === 5 ? $trimmed.':00' : $trimmed;
    }
}
