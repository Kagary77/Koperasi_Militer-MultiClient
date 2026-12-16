<?php

namespace App\Modules\Ordering\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ============================================================================
 * NOTIFIKASI PERUBAHAN STATUS PESANAN ONLINE (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Mengirimkan pembaruan status pesanan (diproses, siap diambil, selesai,
 *   lunas, atau dibatalkan beserta informasi SOP Refund) melalui notifikasi
 *   in-app (`database`) dan Email (`mail` via SMTP).
 *
 * Korelasi:
 *   - Dikirim oleh : `App\Modules\Ordering\Services\KoperasiOrderService`
 *                    dan `App\Modules\Payments\Services\PaymentWebhookService` (saat lunas).
 *   - Penerima     : `App\Models\Customer`.
 * ============================================================================
 */
class OrderStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $koperasiId,
        public string $koperasiName,
        public int $orderId,
        public string $orderNumber,
        public string $status,
        public string $message,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (is_string($notifiable->email ?? null) && trim($notifiable->email) !== '') {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * Format surel pemberitahuan status pesanan berbahasa Indonesia.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = is_string($notifiable->name ?? null) && $notifiable->name !== ''
            ? $notifiable->name
            : 'Anggota';

        $statusLabel = $this->statusLabel($this->status);

        return (new MailMessage)
            ->subject("[{$this->koperasiName}] Pesanan {$this->orderNumber} — {$statusLabel}")
            ->greeting("Halo {$recipientName},")
            ->line($this->message)
            ->line("Nomor Pesanan: {$this->orderNumber}")
            ->line("Status Terbaru: {$statusLabel}")
            ->salutation("Hormat kami,\n{$this->koperasiName}");
    }

    /**
     * Payload JSON yang disimpan pada tabel `notifications`.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_status_changed',
            'koperasi_id' => $this->koperasiId,
            'koperasi_name' => $this->koperasiName,
            'order_id' => $this->orderId,
            'order_number' => $this->orderNumber,
            'status' => $this->status,
            'message' => $this->message,
        ];
    }

    /**
     * Menerjemahkan kode status internal menjadi label ramah pengguna.
     */
    private function statusLabel(string $status): string
    {
        return match ($status) {
            'paid' => 'Pembayaran Diterima',
            'processing' => 'Sedang Disiapkan',
            'ready' => 'Siap Diambil di Loket',
            'completed' => 'Selesai Diambil',
            'cancelled' => 'Dibatalkan',
            default => strtoupper($status),
        };
    }
}
