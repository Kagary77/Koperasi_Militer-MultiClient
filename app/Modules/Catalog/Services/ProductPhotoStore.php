<?php

namespace App\Modules\Catalog\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * ============================================================================
 * LAYANAN PENYIMPANAN & KOMPRESI FOTO PRODUK WEBP (Modul Catalog)
 * ============================================================================
 * Fungsi:
 *   Mengoptimalkan foto produk unggahan Admin Koperasi sebelum disimpan ke
 *   disk `public` (`products/{koperasi_id}/{uuid}.webp`):
 *   1. Memperkecil dimensi secara proporsional agar sisi terpanjang maks. 800px.
 *   2. Mempertahankan transparansi (alpha channel) pada gambar PNG/WebP.
 *   3. Mengonversi & mengompresi ke format WebP (kualitas 80) agar halaman
 *      etalase Pelanggan dan Terminal POS tetap ringan dimuat.
 *
 * Korelasi:
 *   - Dipanggil oleh : Komponen Livewire `catalog::product-manager`.
 *   - Kolom DB       : `products.image_path` (dibaca via `Product::imageUrl()`
 *                      dan `Storage::disk('public')->url(...)` di `catalog::storefront`).
 *   - Prasyarat      : Symlink `php artisan storage:link` harus aktif.
 * ============================================================================
 */
final class ProductPhotoStore
{
    public const MAX_SIDE = 800;

    public const WEBP_QUALITY = 80;

    /**
     * Memproses dan menyimpan foto produk pada direktori terisolasi per koperasi.
     *
     * @throws RuntimeException Jika berkas tidak dapat dibaca sebagai gambar valid.
     */
    public function store(UploadedFile $file, int $koperasiId): string
    {
        $directory = "products/{$koperasiId}";

        // Gunakan GD untuk resize & konversi WebP jika ekstensi tersedia
        if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
            $rawBytes = @file_get_contents((string) $file->getRealPath());
            $source = is_string($rawBytes) && $rawBytes !== '' ? @imagecreatefromstring($rawBytes) : false;

            if ($source === false) {
                throw new RuntimeException('Berkas bukan gambar yang valid.');
            }

            $width = imagesx($source);
            $height = imagesy($source);
            $scale = min(1, self::MAX_SIDE / max(1, max($width, $height)));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));

            // Gunakan imagecreatetruecolor + alpha blending agar latar transparan PNG tidak menjadi hitam
            $target = imagecreatetruecolor($targetWidth, $targetHeight);
            if ($target === false) {
                unset($source);
                throw new RuntimeException('Gambar gagal diproses.');
            }

            imagealphablending($target, false);
            imagesavealpha($target, true);
            $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $transparent);
            }

            imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            $encoded = imagewebp($target, null, self::WEBP_QUALITY);
            $webp = (string) ob_get_clean();

            unset($source, $target);

            if ($encoded && $webp !== '') {
                $path = "{$directory}/".Str::uuid().'.webp';
                Storage::disk('public')->put($path, $webp);

                return $path;
            }
        }

        // Fallback aman jika dukungan WebP pada ekstensi GD tidak aktif
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $fileName = Str::uuid().".{$extension}";
        $file->storePubliclyAs($directory, $fileName, 'public');

        return "{$directory}/{$fileName}";
    }

    /**
     * Menghapus berkas foto produk lama dari disk `public` secara aman.
     */
    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }
}
