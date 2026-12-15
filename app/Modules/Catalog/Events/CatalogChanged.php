<?php

namespace App\Modules\Catalog\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ============================================================================
 * EVENT REAL-TIME PERUBAHAN KATALOG & STOK (Modul Catalog)
 * ============================================================================
 * Fungsi:
 *   Menyiarkan sinyal ringan (`product_id`) ke kanal publik per tenant
 *   (`koperasi.{koperasi_id}.catalog`) setiap kali terjadi perubahan produk,
 *   harga, ketersediaan, atau stok (baik dari Admin Koperasi, POS, Checkout
 *   Online, Void, maupun pembatalan otomatis QRIS).
 *
 * Keamanan & Integritas:
 *   - Mengimplementasikan `ShouldDispatchAfterCommit` sehingga event hanya
 *     dikirim apabila transaksi database MariaDB benar-benar sukses commit.
 *   - Hanya mengirim `product_id` (tanpa data sensitif seperti HPP/cost_price).
 *
 * Korelasi:
 *   - Dipicu oleh : `ProductStockService`, `⚡product-manager`, `PosService`,
 *                   `PosVoidService`, `KoperasiOrderService`, `CustomerCheckoutService`,
 *                   dan `PaymentWebhookService`.
 *   - Konsumen    : Laravel Reverb / Echo pada sisi klien dan pengujian otomatis.
 * ============================================================================
 */
final class CatalogChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $koperasiId,
        public int $productId,
    ) {}

    /**
     * Nama kanal broadcast yang terisolasi per unit koperasi.
     */
    public static function channelName(int $koperasiId): string
    {
        return 'koperasi.'.$koperasiId.'.catalog';
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel(self::channelName($this->koperasiId))];
    }

    public function broadcastAs(): string
    {
        return 'CatalogChanged';
    }

    /**
     * @return array<string, int>
     */
    public function broadcastWith(): array
    {
        return ['product_id' => $this->productId];
    }
}
