<?php

namespace App\Modules\Ordering\Services;

use App\Models\Koperasi;
use App\Models\User;
use App\Services\Shared\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * ============================================================================
 * LAYANAN MANAJEMEN KARYAWAN KOPERASI (Modul Ordering — UC-22)
 * ============================================================================
 * Fungsi:
 *   Mengelola siklus hidup akun staf internal pada satu unit koperasi
 *   (peran `admin_koperasi` dan `kasir`):
 *   1. Pembuatan akun karyawan baru yang langsung terikat pada `koperasi_id`.
 *   2. Pembaruan profil, peran, dan kata sandi (opsional) dengan proteksi agar
 *      unit koperasi tidak pernah kehilangan Admin Koperasi aktif terakhir.
 *   3. Aktivasi & penonaktifan akun karyawan. Saat dinonaktifkan, `remember_token`
 *      langsung dirotasi dan middleware `SetKoperasiContext` otomatis memutus
 *      sesi aktif karyawan tersebut pada permintaan berikutnya.
 *
 * Korelasi:
 *   - Tabel DB       : `users`, `audit_logs`.
 *   - Middleware     : `App\Http\Middleware\SetKoperasiContext` (auto-logout staf nonaktif).
 *   - Konsumen UI    : Komponen Livewire `ordering::employee-manager`.
 *   - Keamanan       : Seluruh perubahan kritis dijalankan dalam `DB::transaction`
 *                      dengan `lockForUpdate()` dan dicatat lengkap ke `AuditLogger`.
 * ============================================================================
 */
final class EmployeeService
{
    /** @var list<string> */
    public const ALLOWED_ROLES = ['admin_koperasi', 'kasir'];

    public function __construct(
        private AuditLogger $audit,
    ) {}

    /**
     * Membuat akun karyawan baru (`admin_koperasi` atau `kasir`) pada koperasi terkait.
     *
     * @param  array{name: string, email: string, role: string, password: string}  $data
     */
    public function create(Koperasi $koperasi, array $data, ?User $actor = null): User
    {
        $this->assertValidRole($data['role']);

        return DB::transaction(function () use ($koperasi, $data, $actor): User {
            $employee = new User;
            $employee->forceFill([
                'koperasi_id' => $koperasi->id,
                'name' => trim($data['name']),
                'email' => Str::lower(trim($data['email'])),
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();

            $this->audit->record(
                action: 'employee_created',
                modelType: User::class,
                modelId: $employee->id,
                oldValues: null,
                newValues: $employee->only(['name', 'email', 'role', 'is_active']),
                koperasiId: (int) $koperasi->id,
                userId: $actor?->id,
            );

            return $employee;
        });
    }

    /**
     * Memperbarui data, peran, dan (opsional) kata sandi karyawan secara atomik.
     *
     * @param  array{name: string, email: string, role: string, password?: string|null}  $data
     */
    public function update(Koperasi $koperasi, User $employee, array $data, User $actor): User
    {
        $this->assertOwnedByKoperasi($koperasi, $employee);
        $this->assertValidRole($data['role']);

        return DB::transaction(function () use ($koperasi, $employee, $data, $actor): User {
            // Kunci baris karyawan + cek jumlah Admin aktif di dalam transaksi (cegah race condition)
            $locked = User::query()
                ->where('koperasi_id', $koperasi->id)
                ->lockForUpdate()
                ->findOrFail($employee->id);

            if (
                $locked->role === 'admin_koperasi'
                && $data['role'] !== 'admin_koperasi'
                && $this->lockedActiveAdminCount((int) $koperasi->id) <= 1
            ) {
                throw new DomainException('Tidak dapat mengubah peran Admin Koperasi aktif terakhir.');
            }

            $before = $locked->only(['name', 'email', 'role', 'is_active']);

            $attributes = [
                'name' => trim($data['name']),
                'email' => Str::lower(trim($data['email'])),
                'role' => $data['role'],
            ];

            if (! empty($data['password'])) {
                $attributes['password'] = Hash::make((string) $data['password']);
            }

            $locked->forceFill($attributes)->save();

            $this->audit->record(
                action: 'employee_updated',
                modelType: User::class,
                modelId: $locked->id,
                oldValues: $before,
                newValues: $locked->only(['name', 'email', 'role', 'is_active']),
                koperasiId: (int) $koperasi->id,
                userId: (int) $actor->id,
            );

            return $locked;
        });
    }

    /**
     * Mengaktifkan atau menonaktifkan akun karyawan dengan proteksi anti-lockout admin terakhir.
     */
    public function setActive(Koperasi $koperasi, User $employee, bool $active, User $actor): User
    {
        $this->assertOwnedByKoperasi($koperasi, $employee);

        if (! $active && (int) $employee->id === (int) $actor->id) {
            throw new DomainException('Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        return DB::transaction(function () use ($koperasi, $employee, $active, $actor): User {
            $locked = User::query()
                ->where('koperasi_id', $koperasi->id)
                ->lockForUpdate()
                ->findOrFail($employee->id);

            if (
                ! $active
                && $locked->role === 'admin_koperasi'
                && $this->lockedActiveAdminCount((int) $koperasi->id) <= 1
            ) {
                throw new DomainException('Tidak dapat menonaktifkan Admin Koperasi aktif terakhir.');
            }

            $before = ['is_active' => $locked->is_active];
            $attributes = ['is_active' => $active];

            // Rotasi remember_token membatalkan cookie "Ingat Saya" agar staf nonaktif tidak dapat masuk kembali
            if (! $active) {
                $attributes['remember_token'] = Str::random(60);
            }

            $locked->forceFill($attributes)->save();

            $this->audit->record(
                action: $active ? 'employee_activated' : 'employee_deactivated',
                modelType: User::class,
                modelId: $locked->id,
                oldValues: $before,
                newValues: ['is_active' => $active],
                koperasiId: (int) $koperasi->id,
                userId: (int) $actor->id,
            );

            return $locked;
        });
    }

    private function assertOwnedByKoperasi(Koperasi $koperasi, User $employee): void
    {
        if (
            (int) $employee->koperasi_id !== (int) $koperasi->id
            || ! in_array($employee->role, self::ALLOWED_ROLES, true)
        ) {
            throw new DomainException('Karyawan tidak ditemukan pada koperasi ini.');
        }
    }

    private function assertValidRole(string $role): void
    {
        if (! in_array($role, self::ALLOWED_ROLES, true)) {
            throw new DomainException('Peran karyawan tidak valid.');
        }
    }

    /**
     * Menghitung jumlah Admin Koperasi aktif dengan row lock agar dua aksi paralel tidak menghapus admin terakhir.
     */
    private function lockedActiveAdminCount(int $koperasiId): int
    {
        return User::query()
            ->where('koperasi_id', $koperasiId)
            ->where('role', 'admin_koperasi')
            ->where('is_active', true)
            ->lockForUpdate()
            ->count();
    }
}
