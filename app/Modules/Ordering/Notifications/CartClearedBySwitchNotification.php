<?php

namespace App\Modules\Ordering\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class CartClearedBySwitchNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $previousKoperasiId,
        public readonly string $previousKoperasiName,
        public readonly int $newKoperasiId,
        public readonly string $newKoperasiName,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'cart_cleared_by_switch',
            'previous_koperasi_id' => $this->previousKoperasiId,
            'previous_koperasi_name' => $this->previousKoperasiName,
            'new_koperasi_id' => $this->newKoperasiId,
            'new_koperasi_name' => $this->newKoperasiName,
            'message' => "Keranjang Anda di {$this->previousKoperasiName} dikosongkan karena Anda berpindah berbelanja ke {$this->newKoperasiName}.",
        ];
    }
}
