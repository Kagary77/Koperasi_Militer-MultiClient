<?php

namespace App\Modules\Ordering\Services;

use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Koperasi;
use App\Models\Order;
use App\Modules\Ordering\Exceptions\OrderingException;
use App\Services\Shared\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * LAYANAN PENGAJUAN PENGADUAN PELANGGAN (Modul Ordering — UC-11)
 * ============================================================================
 * Fungsi:
 *   Memproses pengajuan tiket pengaduan baru oleh pelanggan terhadap layanan
 *   maupun pesanan online tertentu secara atomik:
 *   1. Memvalidasi keaktifan akun pelanggan, unit koperasi, kategori pengaduan,
 *      serta kepemilikan pesanan apabila `order_id` ditautkan.
 *   2. Menyimpan lampiran foto bukti (opsional) ke format WebP melalui
 *      `ComplaintAttachmentStore`.
 *   3. Membuat baris `complaints` berstatus awal `open` dan mencatat jejak
 *      audit pada `audit_logs`.
 *
 * Korelasi:
 *   - Tabel DB        : `complaints`, `orders`, `koperasis`, `audit_logs`.
 *   - Konsumen UI     : Komponen Livewire `ordering::customer-complaints`.
 *   - Tindak Lanjut   : Ditanggapi oleh Admin Koperasi melalui `ComplaintService::respond()`
 *                       yang otomatis mengirim `ComplaintRespondedNotification` (Email + DB).
 * ============================================================================
 */
final class CustomerComplaintService
{
    /** @var array<string, string> */
    public const CATEGORIES = [
        'product_quality' => 'Kualitas Produk',
        'service' => 'Pelayanan Loket',
        'payment' => 'Pembayaran QRIS',
        'other' => 'Lainnya',
    ];

    public function __construct(
        private ComplaintAttachmentStore $attachments,
        private AuditLogger $audit,
    ) {}

    /**
     * Membuat tiket pengaduan baru dari pelanggan secara atomik.
     *
     * @param  array{
     *     koperasi_id?: ?int,
     *     order_id?: ?int,
     *     category: string,
     *     subject: string,
     *     description: string
     * }  $data
     *
     * @throws OrderingException
     */
    public function submit(Customer $customer, array $data, ?UploadedFile $attachment = null): Complaint
    {
        if (! $customer->isActive() || ! $customer->hasVerifiedEmail()) {
            throw OrderingException::unauthorizedAction('Akun pelanggan harus aktif dan surel terverifikasi untuk mengajukan pengaduan.');
        }

        $category = trim((string) ($data['category'] ?? ''));
        if (! array_key_exists($category, self::CATEGORIES)) {
            throw OrderingException::unauthorizedAction("Kategori pengaduan '{$category}' tidak valid.");
        }

        $subject = trim((string) ($data['subject'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));

        if ($subject === '' || $description === '') {
            throw OrderingException::unauthorizedAction('Subjek dan rincian pengaduan wajib diisi.');
        }

        // Tentukan unit koperasi: jika ditautkan ke pesanan, wajib milik pelanggan & koperasi mengikuti pesanan tersebut
        $order = null;
        $orderId = isset($data['order_id']) && (int) $data['order_id'] > 0 ? (int) $data['order_id'] : null;

        if ($orderId !== null) {
            $order = Order::query()
                ->withoutGlobalScope('koperasi')
                ->where('customer_id', $customer->id)
                ->find($orderId);

            if (! $order instanceof Order) {
                throw OrderingException::unauthorizedAction('Pesanan yang dipilih tidak ditemukan atau bukan milik akun Anda.');
            }

            $koperasi = Koperasi::query()->findOrFail($order->koperasi_id);
        } else {
            $koperasiId = (int) ($data['koperasi_id'] ?? 0);
            $koperasi = Koperasi::query()->find($koperasiId);

            if (! $koperasi instanceof Koperasi || ! $koperasi->isActive()) {
                throw OrderingException::koperasiInactive();
            }
        }

        // Simpan lampiran bukti DI LUAR transaksi database agar operasi I/O disk tidak menahan lock MariaDB
        $attachmentPath = $attachment instanceof UploadedFile
            ? $this->attachments->store($attachment, (int) $koperasi->id)
            : null;

        return DB::transaction(function () use ($customer, $koperasi, $order, $category, $subject, $description, $attachmentPath): Complaint {
            $complaint = new Complaint;
            $complaint->forceFill([
                'koperasi_id' => $koperasi->id,
                'customer_id' => $customer->id,
                'order_id' => $order?->id,
                'category' => $category,
                'subject' => $subject,
                'description' => $description,
                'attachment_path' => $attachmentPath,
                'status' => 'open',
                'admin_response' => null,
            ])->save();

            $this->audit->record(
                action: 'complaint_submitted_by_customer',
                modelType: Complaint::class,
                modelId: $complaint->id,
                oldValues: null,
                newValues: [
                    'customer_id' => (int) $customer->id,
                    'order_id' => $order?->id,
                    'category' => $category,
                    'subject' => $subject,
                    'has_attachment' => $attachmentPath !== null,
                ],
                koperasiId: (int) $koperasi->id,
                userId: null,
                actorType: 'user',
            );

            return $complaint;
        });
    }
}
