<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * ============================================================================
 * CONTROLLER AUTENTIKASI & VERIFIKASI SUREL PELANGGAN (guard: `customer`)
 * ============================================================================
 * Fungsi:
 *   Mengelola seluruh siklus autentikasi pelanggan berbasis Email (SMTP):
 *   1. Registrasi mandiri & pengiriman otomatis Email verifikasi akun.
 *   2. Login aman dengan proteksi lockout (maks. 5 percobaan gagal / 15 menit)
 *      dan pemeriksaan status aktif (`is_active`).
 *   3. Verifikasi alamat surel via signed URL (`customer.verification.verify`)
 *      dan kirim ulang tautan verifikasi.
 *   4. Lupa kata sandi & atur ulang kata sandi menggunakan broker `customers`.
 *   5. Logout aman khusus guard `customer`.
 *
 * Korelasi:
 *   - Rute       : routes/customer.php (`customer.login`, `customer.register`,
 *                  `customer.verification.*`, `customer.password.*`, `customer.logout`).
 *   - Model      : App\Models\Customer (guard `customer`, broker `customers`).
 *   - Notifikasi : VerifyCustomerEmailNotification & ResetCustomerPasswordNotification.
 *   - View       : resources/views/customer/auth/* (Tahap P1B).
 * ============================================================================
 */
final class CustomerAuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900; // 15 menit

    // ------------------------------------------------------------------------
    // 1. LOGIN & LOGOUT PELANGGAN
    // ------------------------------------------------------------------------

    public function showLogin(): View
    {
        return view('customer.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ], [], [
            'email' => 'surel',
            'password' => 'kata sandi',
        ]);

        $email = strtolower(trim($validated['email']));
        $throttleKey = $this->loginThrottleKey($email, (string) $request->ip());

        // Cegah brute-force login pelanggan dengan lockout 15 menit setelah 5 kegagalan
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($throttleKey) / 60));

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => "Terlalu banyak percobaan masuk gagal. Silakan coba lagi dalam {$minutes} menit."]);
        }

        $customer = Customer::query()->where('email', $email)->first();

        if (
            ! $customer instanceof Customer
            || ! Hash::check($validated['password'], (string) $customer->password)
        ) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Surel atau kata sandi tidak sesuai.']);
        }

        if (! $customer->isActive()) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Akun Anda sedang dinonaktifkan. Silakan hubungi pengelola koperasi.']);
        }

        RateLimiter::clear($throttleKey);
        Auth::guard('customer')->login($customer, (bool) ($validated['remember'] ?? false));
        $request->session()->regenerate();

        // Jika belum verifikasi surel, arahkan ke halaman pemberitahuan verifikasi
        if (! $customer->hasVerifiedEmail()) {
            return redirect()
                ->route('customer.verification.notice')
                ->with('status', 'Berhasil masuk. Silakan verifikasi alamat surel Anda untuk mulai berbelanja.');
        }

        return redirect()->intended(route('customer.landing'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('customer.landing')
            ->with('status', 'Anda telah keluar dari akun pelanggan.');
    }

    // ------------------------------------------------------------------------
    // 2. REGISTRASI PELANGGAN BARU
    // ------------------------------------------------------------------------

    public function showRegister(): View
    {
        return view('customer.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => trim((string) $request->input('phone')) === '' ? null : trim((string) $request->input('phone')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('customers', 'email')],
            'phone' => ['nullable', 'string', 'max:25', Rule::unique('customers', 'phone')],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ], [], [
            'name' => 'nama lengkap',
            'email' => 'alamat surel',
            'phone' => 'nomor telepon',
            'password' => 'kata sandi',
        ]);

        $customer = new Customer;
        $customer->forceFill([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'is_active' => true,
            'email_verified_at' => null,
        ])->save();

        // Memicu listener pengiriman VerifyCustomerEmailNotification secara otomatis via SMTP
        event(new Registered($customer));

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()
            ->route('customer.verification.notice')
            ->with('status', 'Pendaftaran berhasil! Tautan verifikasi telah dikirim ke surel Anda.');
    }

    // ------------------------------------------------------------------------
    // 3. VERIFIKASI ALAMAT SUREL (SMTP SIGNED URL)
    // ------------------------------------------------------------------------

    public function showVerificationNotice(): View|RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        if ($customer->hasVerifiedEmail()) {
            return redirect()->route('customer.landing');
        }

        return view('customer.auth.verify-email', [
            'customer' => $customer,
        ]);
    }

    public function verifyEmail(Request $request, string $id, string $hash): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        // Verifikasi ketat terhadap pemilik sesi guard `customer` agar tidak tertukar dengan guard `web`
        abort_unless(
            (string) $customer->getKey() === $id
            && hash_equals(sha1((string) $customer->getEmailForVerification()), $hash),
            403,
            'Tautan verifikasi surel tidak valid atau bukan milik akun Anda.',
        );

        if (! $customer->hasVerifiedEmail()) {
            $customer->markEmailAsVerified();
            event(new Verified($customer));
        }

        return redirect()
            ->route('customer.landing')
            ->with('status', 'Alamat surel Anda berhasil diverifikasi. Selamat berbelanja di koperasi!');
    }

    public function resendVerificationEmail(): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        if ($customer->hasVerifiedEmail()) {
            return redirect()->route('customer.landing');
        }

        $customer->sendEmailVerificationNotification();

        return back()->with('status', 'Tautan verifikasi surel baru telah dikirim ulang ke '.$customer->email.'.');
    }

    // ------------------------------------------------------------------------
    // 4. LUPA & ATUR ULANG KATA SANDI (BROKER: `customers`)
    // ------------------------------------------------------------------------

    public function showForgotPassword(): View
    {
        return view('customer.auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:150'],
        ], [], ['email' => 'alamat surel']);

        $email = strtolower(trim($validated['email']));

        Password::broker('customers')->sendResetLink(['email' => $email]);

        // Pesan generik untuk mencegah enumerasi akun (account enumeration protection)
        return back()->with(
            'status',
            'Jika alamat surel terdaftar, tautan pengaturan ulang kata sandi telah dikirim ke kotak masuk Anda.',
        );
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('customer.auth.reset-password', [
            'token' => $token,
            'email' => strtolower(trim((string) $request->query('email', ''))),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ], [], [
            'email' => 'alamat surel',
            'password' => 'kata sandi baru',
        ]);

        $status = Password::broker('customers')->reset(
            $validated,
            function (Customer $customer, string $password): void {
                $customer->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($customer));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa.']);
        }

        return redirect()
            ->route('customer.login')
            ->with('status', 'Kata sandi Anda berhasil diperbarui. Silakan masuk dengan kata sandi baru.');
    }

    private function loginThrottleKey(string $email, string $ip): string
    {
        return 'customer-login:'.sha1($email.'|'.$ip);
    }
}
