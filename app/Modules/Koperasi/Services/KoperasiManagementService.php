<?php

namespace App\Modules\Koperasi\Services;

use App\Models\Koperasi;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class KoperasiManagementService
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Membuat unit koperasi baru beserta akun Admin Koperasi perdana secara atomik.
     *
     * @param  array{
     *     name: string,
     *     address: string,
     *     phone?: ?string,
     *     open_time?: ?string,
     *     close_time?: ?string,
     *     bank_name?: ?string,
     *     bank_account_number?: ?string,
     *     gateway_merchant_id?: ?string,
     *     api_key?: ?string,
     *     webhook_secret?: ?string
     * }  $koperasiData
     * @param  array{name: string, email: string, password: string}  $adminData
     * @return array{koperasi: Koperasi, admin: User}
     */
    public function createWithInitialAdmin(array $koperasiData, array $adminData, User $actor): array
    {
        return DB::transaction(function () use ($koperasiData, $adminData): array {
            $slug = $this->generateUniqueSlug($koperasiData['name']);

            $credentials = [];
            if (($apiKey = $this->nullableTrim($koperasiData['api_key'] ?? null)) !== null) {
                $credentials['api_key'] = $apiKey;
            }
            if (($webhookSecret = $this->nullableTrim($koperasiData['webhook_secret'] ?? null)) !== null) {
                $credentials['webhook_secret'] = $webhookSecret;
            }

            $koperasi = new Koperasi;
            $koperasi->forceFill([
                'name' => trim($koperasiData['name']),
                'slug' => $slug,
                'address' => trim($koperasiData['address']),
                'phone' => $this->nullableTrim($koperasiData['phone'] ?? null),
                'status' => self::STATUS_ACTIVE,
                'open_time' => $this->nullableTrim($koperasiData['open_time'] ?? null) ?? '08:00:00',
                'close_time' => $this->nullableTrim($koperasiData['close_time'] ?? null) ?? '17:00:00',
                'bank_name' => $this->nullableTrim($koperasiData['bank_name'] ?? null) ?? 'BRI',
                'bank_account_number' => $this->nullableTrim($koperasiData['bank_account_number'] ?? null) ?? '-',
                'gateway_merchant_id' => $this->nullableTrim($koperasiData['gateway_merchant_id'] ?? null) ?? '-',
                'gateway_credentials' => $credentials !== [] ? $credentials : [],
            ])->save();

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

            $this->audit->record(
                action: 'koperasi_created',
                modelType: Koperasi::class,
                modelId: $koperasi->id,
                oldValues: null,
                newValues: [
                    'name' => $koperasi->name,
                    'slug' => $koperasi->slug,
                    'status' => $koperasi->status,
                    'initial_admin_email' => $admin->email,
                ],
                actorType: 'user',
                koperasiId: $koperasi->id,
            );

            return [
                'koperasi' => $koperasi,
                'admin' => $admin,
            ];
        });
    }

    /**
     * Memperbarui profil, jam operasional, rekening, dan kredensial QRIS koperasi.
     *
     * @param  array{
     *     name: string,
     *     address: string,
     *     phone?: ?string,
     *     open_time?: ?string,
     *     close_time?: ?string,
     *     bank_name?: ?string,
     *     bank_account_number?: ?string,
     *     gateway_merchant_id?: ?string,
     *     api_key?: ?string,
     *     webhook_secret?: ?string
     * }  $data
     */
    public function updateProfileAndGateway(Koperasi $koperasi, array $data, User $actor): Koperasi
    {
        return DB::transaction(function () use ($koperasi, $data): Koperasi {
            $locked = Koperasi::query()->lockForUpdate()->findOrFail($koperasi->id);
            $existingCreds = is_array($locked->gateway_credentials) ? $locked->gateway_credentials : [];

            $oldValues = [
                'name' => $locked->name,
                'address' => $locked->address,
                'phone' => $locked->phone,
                'has_merchant_id' => $locked->gateway_merchant_id !== null && $locked->gateway_merchant_id !== '-',
                'has_api_key' => isset($existingCreds['api_key']),
                'has_webhook_secret' => isset($existingCreds['webhook_secret']),
            ];

            $newCreds = $existingCreds;
            if (($newApiKey = $this->nullableTrim($data['api_key'] ?? null)) !== null) {
                $newCreds['api_key'] = $newApiKey;
            }
            if (($newWebhookSecret = $this->nullableTrim($data['webhook_secret'] ?? null)) !== null) {
                $newCreds['webhook_secret'] = $newWebhookSecret;
            }

            $updates = [
                'name' => trim($data['name']),
                'address' => trim($data['address']),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'open_time' => $this->nullableTrim($data['open_time'] ?? null) ?? $locked->open_time,
                'close_time' => $this->nullableTrim($data['close_time'] ?? null) ?? $locked->close_time,
                'bank_name' => $this->nullableTrim($data['bank_name'] ?? null) ?? ($locked->bank_name ?: 'BRI'),
                'bank_account_number' => $this->nullableTrim($data['bank_account_number'] ?? null) ?? ($locked->bank_account_number ?: '-'),
                'gateway_merchant_id' => $this->nullableTrim($data['gateway_merchant_id'] ?? null) ?? ($locked->gateway_merchant_id ?: '-'),
                'gateway_credentials' => $newCreds,
            ];

            $locked->forceFill($updates)->save();

            $this->audit->record(
                action: 'koperasi_updated',
                modelType: Koperasi::class,
                modelId: $locked->id,
                oldValues: $oldValues,
                newValues: [
                    'name' => $locked->name,
                    'address' => $locked->address,
                    'phone' => $locked->phone,
                    'has_merchant_id' => $locked->gateway_merchant_id !== null && $locked->gateway_merchant_id !== '-',
                    'has_api_key' => isset($newCreds['api_key']),
                    'has_webhook_secret' => isset($newCreds['webhook_secret']),
                ],
                actorType: 'user',
                koperasiId: $locked->id,
            );

            return $locked;
        });
    }

    /**
     * Mengubah status operasional koperasi ('active' <-> 'inactive').
     */
    public function setStatus(Koperasi $koperasi, string $status, User $actor): Koperasi
    {
        if (! in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true)) {
            throw new InvalidArgumentException('Status koperasi tidak valid.');
        }

        return DB::transaction(function () use ($koperasi, $status): Koperasi {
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
                actorType: 'user',
                koperasiId: $locked->id,
            );

            return $locked;
        });
    }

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
}
