<?php

namespace App\Modules\Catalog\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ============================================================================
 * NOTIFIKASI PENGHAPUSAN ITEM KERANJANG (Modul Catalog)
 * ============================================================================
 * Fungsi:
 *   Memberitahukan pelanggan melalui notifikasi in-app (`database`) dan Email
 *   (`mail` via SMTP) apabila produk di keranjang belanjanya dihapus otomatis
 *   karena stok habis, dinonaktifkan, atau dihapus oleh pengelola koperasi.
 *
 * Korelasi:
 *   - Dikirim oleh : `App\Modules\Catalog\Services\CartInvalidationService`.
 *   - Penerima     : `App\Models\Customer` (memakai alamat `customers.email`).
 *   - Tabel terkait: `notifications` (channel database) & SMTP (channel mail).
 * ============================================================================
 */
class CartItemRemovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $koperasiId,
        public string $koperasiName,
        public int $productId,
        public string $productName,
        public string $reason,
    ) {
        // Pastikan email/notifikasi hanya dikirim jika transaksi DB pemanggil sukses commit
        $this->afterCommit();
    }

    /**
     * Mengaktifkan kanal `database` selalu, dan `mail` apabila pelanggan memiliki alamat surel.
     *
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
     * Format surel pemberitahuan penghapusan item keranjang.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = is_string($notifiable->name ?? null) && $notifiable->name !== ''
            ? $notifiable->name
            : 'Anggota';

        return (new MailMessage)
            ->subject("[{$this->koperasiName}] Pemberitahuan Perubahan Keranjang Belanja")
            ->greeting("Halo {$recipientName},")
            ->line("Item \"{$this->productName}\" telah dihapus secara otomatis dari keranjang belanja Anda di {$this->koperasiName}.")
            ->line("Alasan: {$this->reason}.")
            ->line('Silakan periksa kembali keranjang belanja Anda untuk memilih produk pengganti yang tersedia.')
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
            'type' => 'cart_item_removed',
            'koperasi_id' => $this->koperasiId,
            'koperasi_name' => $this->koperasiName,
            'product_id' => $this->productId,
            'product_name' => $this->productName,
            'reason' => $this->reason,
            'message' => "Item \"{$this->productName}\" di {$this->koperasiName} dihapus dari keranjang Anda karena {$this->reason}.",
        ];
    }
}
