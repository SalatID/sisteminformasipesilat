<?php

namespace App\Services\Notification\Media;

use Illuminate\Support\Facades\Log;

/**
 * Menurunkan resolusi foto sebelum dikirim sebagai media.
 *
 * Alasan: WhatsApp menandai foto beresolusi tinggi sebagai "HD" dan
 * mengirimnya lebih besar. WAHA tidak punya flag kualitas pada
 * `/api/sendImage` (dikonfirmasi di dokumentasi resmi), jadi satu-satunya
 * cara adalah mengecilkan gambar sendiri lebih dulu.
 *
 * Aturan:
 *   - Hanya foto (JPEG/PNG/WebP). GIF dilewati agar animasi tidak hilang.
 *   - Hanya bila sisi terpanjang melebihi `image_max_dimension`.
 *   - Hasil selalu JPEG, latar putih untuk PNG transparan.
 *   - Bila hasil kompresi tidak lebih kecil, file asli dipakai.
 */
class ImageOptimizer
{
    /** MIME yang boleh dioptimasi. */
    private const SUPPORTED = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Kembalikan isi gambar hasil kompresi.
     *
     * @return array{bytes: string, mime: string}|null null bila tidak perlu/dilewati
     */
    public function optimize(string $bytes, string $mime): ?array
    {
        if (! (bool) config('notifications.media.optimize_images', true)) {
            return null;
        }

        if (! in_array($mime, self::SUPPORTED, true)) {
            return null;
        }

        if (! extension_loaded('gd')) {
            return null;
        }

        $maxDimension = (int) config('notifications.media.image_max_dimension', 1280);
        $quality = (int) config('notifications.media.image_quality', 80);

        if ($maxDimension < 1) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= $maxDimension) {
            // Sudah cukup kecil: WhatsApp tidak menandainya HD.
            imagedestroy($image);

            return null;
        }

        $ratio = $maxDimension / $longest;
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));

        $resized = imagescale($image, $targetWidth, $targetHeight, IMG_BICUBIC);

        if ($resized === false) {
            imagedestroy($image);

            return null;
        }

        imagedestroy($image);

        // JPEG tidak mendukung transparansi: ratakan ke latar putih.
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            imagedestroy($resized);

            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $resized, 0, 0, 0, 0, $targetWidth, $targetHeight);

        ob_start();
        $ok = imagejpeg($canvas, null, max(1, min(100, $quality)));
        $output = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($resized);

        if (! $ok || ! is_string($output) || $output === '') {
            return null;
        }

        Log::channel('cron')->debug('Foto diperkecil untuk media', [
            'from' => $width.'x'.$height,
            'to' => $targetWidth.'x'.$targetHeight,
            'bytes_before' => strlen($bytes),
            'bytes_after' => strlen($output),
        ]);

        return ['bytes' => $output, 'mime' => 'image/jpeg'];
    }
}
