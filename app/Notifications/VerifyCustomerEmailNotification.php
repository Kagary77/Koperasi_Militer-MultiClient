<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

/**
 * ============================================================================
 * NOTIFIKASI VERIFIKASI SUREL PELANGGAN (app/Notifications/VerifyCustomerEmailNotification.php)
 * ============================================================================
 * Fungsi:
 *   Mengirimkan tautan verifikasi akun berbasis Email (SMTP) kepada pelanggan/
 *   anggota baru sebagai pengganti verifikasi OTP WhatsApp.
 *
 * Korelasi:
 *   - Dipanggil otomatis oleh `App\Models\Customer::sendEmailVerificationNotification()`.
 *   - Menggunakan rute bertanda tangan `customer.verification.verify` (Portal Pelanggan)
 *     dengan fallback aman ke `verification.verify` apabila rute pelanggan belum terdaftar.
 *   - Mengimplementasikan `ShouldQueue` + `afterCommit()` agar pengiriman aman di
 *     dalam transaksi DB dan berjalan instan saat `QUEUE_CONNECTION=sync`.
 * ============================================================================
 */
class VerifyCustomerEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /**
     * Membangun isi email verifikasi akun berbahasa Indonesia.
     */
    protected function buildMailMessage($url): MailMessage
    {
        $appName = (string) config('app.name', 'Koperasi Militer');

        return (new MailMessage)
            ->subject("Verifikasi Alamat Surel — {$appName}")
            ->greeting('Halo,')
            ->line("Terima kasih telah mendaftar pada sistem {$appName}.")
            ->line('Silakan klik tombol di bawah ini untuk memverifikasi alamat surel Anda dan mengaktifkan transaksi belanja koperasi.')
            ->action('Verifikasi Surel Sekarang', $url)
            ->line('Tautan ini berlaku terbatas demi keamanan akun Anda. Jika Anda tidak merasa mendaftar, silakan abaikan surel ini.')
            ->salutation("Hormat kami,\nTim {$appName}");
    }

    /**
     * Menghasilkan tautan verifikasi bertanda tangan digital (signed URL).
     */
    protected function verificationUrl($notifiable): string
    {
        $routeName = Route::has('customer.verification.verify')
            ? 'customer.verification.verify'
            : 'verification.verify';

        return URL::temporarySignedRoute(
            $routeName,
            Carbon::now()->addMinutes((int) Config::get('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1((string) $notifiable->getEmailForVerification()),
            ],
        );
    }
}
