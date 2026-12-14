<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * ============================================================================
 * CONTROLLER PROFIL & KOTAK MASUK NOTIFIKASI PELANGGAN (guard: `customer`)
 * ============================================================================
 * Fungsi:
 *   1. Menampilkan & memperbarui profil pelanggan (nama, email, nomor telepon).
 *      Jika alamat surel diganti, `email_verified_at` otomatis direset dan surel
 *      verifikasi baru segera dikirimkan via SMTP.
 *   2. Mengganti kata sandi pelanggan setelah validasi kata sandi saat ini.
 *   3. Menampilkan daftar notifikasi in-app (`notifications`) hasil pembaruan
 *      status pesanan, penghapusan item keranjang, & tanggapan pengaduan,
 *      beserta aksi tandai sudah dibaca.
 *
 * Korelasi:
 *   - Rute       : routes/customer.php (`customer.profile.*`, `customer.notifications.*`).
 *   - Tabel DB   : `customers`, `notifications`.
 *   - View       : resources/views/customer/account/{profile,notifications}.blade.php (Tahap P1B).
 * ============================================================================
 */
final class CustomerAccountController extends Controller
{
    public function editProfile(): View
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return view('customer.account.profile', [
            'customer' => $customer,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => trim((string) $request->input('phone')) === '' ? null : trim((string) $request->input('phone')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                Rule::unique('customers', 'email')->ignore($customer->id),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:25',
                Rule::unique('customers', 'phone')->ignore($customer->id),
            ],
        ], [], [
            'name' => 'nama lengkap',
            'email' => 'alamat surel',
            'phone' => 'nomor telepon',
        ]);

        $emailChanged = $validated['email'] !== strtolower((string) $customer->email);

        $customer->forceFill([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'email_verified_at' => $emailChanged ? null : $customer->email_verified_at,
        ])->save();

        if ($emailChanged) {
            $customer->sendEmailVerificationNotification();

            return redirect()
                ->route('customer.verification.notice')
                ->with('status', 'Profil diperbarui. Karena surel berubah, silakan verifikasi alamat surel baru Anda.');
        }

        return back()->with('status', 'Profil akun Anda berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ], [], [
            'current_password' => 'kata sandi saat ini',
            'password' => 'kata sandi baru',
        ]);

        if (! Hash::check($validated['current_password'], (string) $customer->password)) {
            return back()->withErrors([
                'current_password' => 'Kata sandi saat ini tidak sesuai.',
            ]);
        }

        $customer->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        return back()->with('status', 'Kata sandi akun berhasil diubah.');
    }

    public function notifications(): View
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $notifications = $customer->notifications()
            ->latest('created_at')
            ->paginate(15);

        return view('customer.account.notifications', [
            'customer' => $customer,
            'notifications' => $notifications,
        ]);
    }

    public function markNotificationRead(string $notificationId): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $notification = $customer->notifications()->where('id', $notificationId)->first();
        if ($notification !== null && $notification->read_at === null) {
            $notification->markAsRead();
        }

        return back()->with('status', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllNotificationsRead(): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        $customer->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Seluruh notifikasi telah ditandai sudah dibaca.');
    }
}
