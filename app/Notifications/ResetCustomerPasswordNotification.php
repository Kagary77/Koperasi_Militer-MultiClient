<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ============================================================================
 * NOTIFIKASI RESET KATA SANDI PELANGGAN (app/Notifications/ResetCustomerPasswordNotification.php)
 * ============================================================================
 * Fungsi:
 *   Mengirimkan tautan pengaturan ulang kata sandi berbasis Email (SMTP) khusus
 *   untuk akun pelanggan (guard `customer`) berbahasa Indonesia.
 *
 * Korelasi:
 *   - Dipanggil otomatis oleh `App\Models\Customer::sendPasswordResetNotification()`.
 *   - Mengarah ke rute `customer.password.reset` pada routes/customer.php.
 *   - Menggunakan broker kata sandi `customers` pada config/auth.php.
 * ============================================================================
 */
class ResetCustomerPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $token,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Menyusun surel tautan reset kata sandi pelanggan berbahasa Indonesia.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $appName = (string) config('app.name', 'Koperasi Militer');
        $expireMinutes = (int) config('auth.passwords.customers.expire', 60);
        $email = method_exists($notifiable, 'getEmailForPasswordReset')
            ? (string) $notifiable->getEmailForPasswordReset()
            : (string) ($notifiable->email ?? '');

        $url = route('customer.password.reset', [
            'token' => $this->token,
            'email' => $email,
        ]);

        return (new MailMessage)
            ->subject("Atur Ulang Kata Sandi — {$appName}")
            ->greeting('Halo,')
            ->line("Kami menerima permintaan pengaturan ulang kata sandi untuk akun pelanggan Anda di {$appName}.")
            ->action('Atur Ulang Kata Sandi', $url)
            ->line("Tautan ini berlaku selama {$expireMinutes} menit.")
            ->line('Jika Anda tidak merasa meminta pengaturan ulang kata sandi, abaikan surel ini.')
            ->salutation("Hormat kami,\nTim {$appName}");
    }
}
