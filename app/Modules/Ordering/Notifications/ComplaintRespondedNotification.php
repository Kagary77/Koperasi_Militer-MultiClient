<?php

namespace App\Modules\Ordering\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ============================================================================
 * NOTIFIKASI TANGGAPAN PENGADUAN PELANGGAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Mengirimkan tanggapan resmi Admin Koperasi atas tiket pengaduan pelanggan
 *   melalui notifikasi in-app (`database`) dan Email (`mail` via SMTP).
 *
 * Korelasi:
 *   - Dikirim oleh : `App\Modules\Ordering\Services\ComplaintService`.
 *   - Penerima     : `App\Models\Customer`.
 * ============================================================================
 */
class ComplaintRespondedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $koperasiId,
        public string $koperasiName,
        public int $complaintId,
        public string $subject,
        public string $status,
        public string $adminResponse,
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
     * Format surel tanggapan pengaduan berbahasa Indonesia.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = is_string($notifiable->name ?? null) && $notifiable->name !== ''
            ? $notifiable->name
            : 'Anggota';

        $statusLabel = $this->statusLabel($this->status);

        return (new MailMessage)
            ->subject("[{$this->koperasiName}] Tanggapan Pengaduan: {$this->subject}")
            ->greeting("Halo {$recipientName},")
            ->line("Pengaduan Anda dengan subjek \"{$this->subject}\" telah ditanggapi oleh Admin {$this->koperasiName}.")
            ->line("Status Pengaduan: {$statusLabel}")
            ->line("Tanggapan Admin: {$this->adminResponse}")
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
            'type' => 'complaint_responded',
            'koperasi_id' => $this->koperasiId,
            'koperasi_name' => $this->koperasiName,
            'complaint_id' => $this->complaintId,
            'subject' => $this->subject,
            'status' => $this->status,
            'admin_response' => $this->adminResponse,
            'message' => "Pengaduan \"{$this->subject}\" diperbarui menjadi {$this->status}: {$this->adminResponse}",
        ];
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'processing' => 'Sedang Ditindaklanjuti',
            'resolved' => 'Selesai / Terselesaikan',
            'rejected' => 'Ditolak',
            default => strtoupper($status),
        };
    }
}
