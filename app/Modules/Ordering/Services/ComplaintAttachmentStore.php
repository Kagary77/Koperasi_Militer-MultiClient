<?php

namespace App\Modules\Ordering\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ============================================================================
 * PENYIMPANAN LAMPIRAN BUKTI PENGADUAN (Modul Ordering)
 * ============================================================================
 * Fungsi:
 *   Menyimpan berkas foto bukti pengaduan pelanggan ke disk `public` pada folder
 *   terisolasi per koperasi (`complaints/{koperasi_id}/...`) sambil mengompresi
 *   dan mengubah format gambar menjadi WebP (maks. lebar 1280px) menggunakan GD
 *   bawaan PHP agar hemat penyimpanan dan cepat dimuat oleh Admin Koperasi.
 *
 * Korelasi:
 *   - Dipanggil oleh : `App\Modules\Ordering\Services\CustomerComplaintService`.
 *   - Kolom DB       : `complaints.attachment_path` (dibaca pada Portal Koperasi
 *                      `ordering::complaint-manager` & Portal Pelanggan).
 * ============================================================================
 */
final class ComplaintAttachmentStore
{
    private const MAX_WIDTH = 1280;

    private const WEBP_QUALITY = 80;

    /**
     * Menyimpan foto bukti tervalidasi sebagai WebP pada disk `public` dan mengembalikan path relatif.
     */
    public function store(UploadedFile $file, int $koperasiId): string
    {
        $directory = "complaints/{$koperasiId}";
        $baseName = now()->format('Ymd_His').'_'.Str::lower(Str::random(10));

        // Konversi & kompresi ke WebP jika ekstensi GD + imagewebp tersedia pada server PHP
        if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
            $rawBytes = @file_get_contents((string) $file->getRealPath());
            $source = is_string($rawBytes) && $rawBytes !== '' ? @imagecreatefromstring($rawBytes) : false;

            if ($source !== false) {
                $width = imagesx($source);
                $height = imagesy($source);

                $target = $source;

                // Perkecil proporsional bila lebar gambar melebihi batas MAX_WIDTH
                if ($width > self::MAX_WIDTH && $height > 0) {
                    $newWidth = self::MAX_WIDTH;
                    $newHeight = max(1, (int) round(($height / $width) * $newWidth));
                    $resized = imagecreatetruecolor($newWidth, $newHeight);

                    if ($resized !== false) {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                        $target = $resized;
                    }
                } else {
                    imagepalettetotruecolor($target);
                    imagealphablending($target, true);
                    imagesavealpha($target, true);
                }

                ob_start();
                $encoded = imagewebp($target, null, self::WEBP_QUALITY);
                $webpBytes = ob_get_clean();

                unset($source, $target);

                if ($encoded && is_string($webpBytes) && $webpBytes !== '') {
                    $relativePath = "{$directory}/{$baseName}.webp";
                    Storage::disk('public')->put($relativePath, $webpBytes);

                    return $relativePath;
                }
            }
        }

        // Fallback aman apabila ekstensi GD WebP tidak aktif di lingkungan tertentu
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $relativePath = "{$directory}/{$baseName}.{$extension}";
        $file->storePubliclyAs($directory, "{$baseName}.{$extension}", 'public');

        return $relativePath;
    }
}
