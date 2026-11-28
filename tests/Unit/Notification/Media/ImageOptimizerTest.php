<?php

namespace Tests\Unit\Notification\Media;

use App\Services\Notification\Media\ImageOptimizer;
use Tests\TestCase;

class ImageOptimizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'notifications.media.optimize_images' => true,
            'notifications.media.image_max_dimension' => 1280,
            'notifications.media.image_quality' => 80,
        ]);
    }

    /**
     * Buat JPEG dengan ukuran tertentu (butuh GD, tersedia di server target).
     */
    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);

        // Pola kotak-kotak agar hasil kompresi tidak terlalu kecil/monoton.
        for ($x = 0; $x < $width; $x += 16) {
            $color = imagecolorallocate($image, $x % 255, ($x * 3) % 255, ($x * 7) % 255);
            imagefilledrectangle($image, $x, 0, $x + 15, $height, $color);
        }

        ob_start();
        imagejpeg($image, null, 95);
        $bytes = ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);

        $color = imagecolorallocate($image, 200, 30, 30);
        imagefilledrectangle($image, 0, 0, (int) ($width / 2), $height, $color);

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    private function dimensions(string $bytes): array
    {
        $info = getimagesizefromstring($bytes);

        return [$info[0], $info[1]];
    }

    public function test_large_photo_is_downscaled_to_max_dimension(): void
    {
        $bytes = $this->jpeg(3000, 2000);

        $result = (new ImageOptimizer)->optimize($bytes, 'image/jpeg');

        $this->assertNotNull($result);
        $this->assertSame('image/jpeg', $result['mime']);

        [$width, $height] = $this->dimensions($result['bytes']);

        $this->assertSame(1280, $width);
        $this->assertSame(853, $height);
        $this->assertSame('image/jpeg', getimagesizefromstring($result['bytes'])['mime']);
    }

    public function test_portrait_photo_uses_longest_side(): void
    {
        $bytes = $this->jpeg(1000, 2500);

        $result = (new ImageOptimizer)->optimize($bytes, 'image/jpeg');

        $this->assertNotNull($result);

        [$width, $height] = $this->dimensions($result['bytes']);

        $this->assertSame(512, $width);
        $this->assertSame(1280, $height);
    }

    public function test_small_photo_is_left_untouched(): void
    {
        $bytes = $this->jpeg(800, 600);

        $this->assertNull((new ImageOptimizer)->optimize($bytes, 'image/jpeg'));
    }

    public function test_png_is_converted_to_jpeg(): void
    {
        $bytes = $this->png(2000, 1500);

        $result = (new ImageOptimizer)->optimize($bytes, 'image/png');

        $this->assertNotNull($result);
        $this->assertSame('image/jpeg', $result['mime']);
        $this->assertSame(1280, $this->dimensions($result['bytes'])[0]);
    }

    public function test_gif_is_skipped_to_keep_animation(): void
    {
        $image = imagecreatetruecolor(2000, 100);
        ob_start();
        imagegif($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        $this->assertNull((new ImageOptimizer)->optimize($bytes, 'image/gif'));
    }

    public function test_video_mime_is_skipped(): void
    {
        $this->assertNull((new ImageOptimizer)->optimize('bukan gambar', 'video/mp4'));
    }

    public function test_invalid_bytes_are_skipped(): void
    {
        $this->assertNull((new ImageOptimizer)->optimize('bukan gambar', 'image/jpeg'));
    }

    public function test_disabled_config_skips_everything(): void
    {
        config(['notifications.media.optimize_images' => false]);

        $this->assertNull((new ImageOptimizer)->optimize($this->jpeg(3000, 2000), 'image/jpeg'));
    }

    public function test_custom_max_dimension_is_respected(): void
    {
        config(['notifications.media.image_max_dimension' => 640]);

        $result = (new ImageOptimizer)->optimize($this->jpeg(3000, 2000), 'image/jpeg');

        $this->assertNotNull($result);
        $this->assertSame(640, $this->dimensions($result['bytes'])[0]);
    }
}
