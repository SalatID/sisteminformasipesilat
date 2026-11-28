<?php

namespace Tests\Unit\Notification\Media;

use App\Services\Notification\Media\DriveLinkResolver;
use App\Services\Notification\Media\MediaCache;
use App\Services\Notification\Media\MediaDownloader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MediaDownloaderTest extends TestCase
{
    /** PNG 1x1 valid. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** JPEG 1x1 valid. */
    private const JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q==';

    private string $relative = 'attendance_media_test_downloader';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'notifications.media.cache_path' => $this->relative,
            'notifications.media.max_bytes' => 1024 * 1024,
            'notifications.media.max_total_bytes' => 25 * 1024 * 1024,
            'notifications.media.timeout' => 5,
        ]);

        File::deleteDirectory(storage_path('app/'.$this->relative));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/'.$this->relative));
        parent::tearDown();
    }

    private function downloader(): MediaDownloader
    {
        return new MediaDownloader(new DriveLinkResolver, new MediaCache);
    }

    private function pngBytes(): string
    {
        return base64_decode(self::PNG);
    }

    private function jpegBytes(): string
    {
        return base64_decode(self::JPEG);
    }

    private function mp4Bytes(): string
    {
        return "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 32);
    }

    public function test_downloads_png_as_image(): void
    {
        Http::fake(['*' => Http::response($this->pngBytes(), 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertTrue($item->isDownloaded());
        $this->assertSame('image', $item->kind);
        $this->assertSame('image/png', $item->mime);
        $this->assertSame(strlen($this->pngBytes()), $item->sizeBytes);
        $this->assertFileExists($item->path);
    }

    public function test_downloads_jpeg_as_image(): void
    {
        Http::fake(['*' => Http::response($this->jpegBytes(), 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertTrue($item->isDownloaded());
        $this->assertSame('image/jpeg', $item->mime);
    }

    public function test_downloads_mp4_as_video(): void
    {
        Http::fake(['*' => Http::response($this->mp4Bytes(), 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertTrue($item->isDownloaded());
        $this->assertSame('video', $item->kind);
        $this->assertSame('video/mp4', $item->mime);
    }

    public function test_http_403_is_failure(): void
    {
        Http::fake(['*' => Http::response('denied', 403)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertFalse($item->isDownloaded());
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('403', (string) $item->error);
    }

    public function test_http_404_is_failure(): void
    {
        Http::fake(['*' => Http::response('missing', 404)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertSame('failed', $item->status);
    }

    public function test_timeout_is_captured_as_failure(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('timed out', (string) $item->error);
    }

    public function test_declared_content_length_over_limit_is_skipped_without_writing(): void
    {
        config(['notifications.media.max_bytes' => 100]);

        Http::fake(['*' => Http::response($this->pngBytes(), 200, ['Content-Length' => '999999'])]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertSame('skipped', $item->status);
        $this->assertStringContainsString('melebihi batas', (string) $item->error);
        $this->assertNull($item->path);
    }

    public function test_body_over_limit_is_skipped(): void
    {
        config(['notifications.media.max_bytes' => 10]);

        Http::fake(['*' => Http::response($this->pngBytes(), 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertSame('skipped', $item->status);
        $this->assertFileDoesNotExist((new MediaCache)->pathFor('abcdefghijklmn', 'png'));
    }

    public function test_non_media_content_is_skipped(): void
    {
        Http::fake(['*' => Http::response('ini teks biasa bukan media', 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertSame('skipped', $item->status);
        $this->assertStringContainsString('tidak didukung', (string) $item->error);
    }

    public function test_cache_hit_makes_no_http_request(): void
    {
        Http::fake(['*' => Http::response($this->pngBytes(), 200)]);

        $first = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');
        $this->assertTrue($first->isDownloaded());

        Http::fake(['*' => Http::response('should not be used', 500)]);

        $second = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertTrue($second->isDownloaded());
        $this->assertSame($first->path, $second->path);
        Http::assertNothingSent();
    }

    public function test_detect_mime_rejects_heic_like_content(): void
    {
        // Header HEIC (ftypheic) bukan ftyp isom → tidak boleh dianggap MP4.
        $heic = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\x00", 32);

        $this->assertNotSame('video/mp4', $this->downloader()->detectMime($heic));
    }

    /**
     * JPEG besar buatan GD untuk menguji penurunan resolusi.
     */
    private function largeJpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);

        for ($x = 0; $x < $width; $x += 32) {
            $color = imagecolorallocate($image, $x % 255, ($x * 5) % 255, ($x * 11) % 255);
            imagefilledrectangle($image, $x, 0, $x + 31, $height, $color);
        }

        ob_start();
        imagejpeg($image, null, 95);
        $bytes = ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    public function test_large_photo_is_stored_downscaled_so_whatsapp_does_not_mark_it_hd(): void
    {
        config([
            'notifications.media.optimize_images' => true,
            'notifications.media.image_max_dimension' => 1280,
            'notifications.media.image_quality' => 80,
        ]);

        $original = $this->largeJpeg(2400, 1800);
        Http::fake(['*' => Http::response($original, 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertTrue($item->isDownloaded());
        $this->assertSame('image/jpeg', $item->mime);
        $this->assertStringEndsWith('.jpg', (string) $item->path);

        $stored = (string) file_get_contents($item->path);
        $info = getimagesizefromstring($stored);

        $this->assertSame(1280, $info[0]);
        $this->assertSame(960, $info[1]);
        $this->assertSame(strlen($stored), $item->sizeBytes);
    }

    public function test_optimization_can_be_disabled(): void
    {
        config(['notifications.media.optimize_images' => false]);

        $original = $this->largeJpeg(2400, 1800);
        Http::fake(['*' => Http::response($original, 200)]);

        $item = $this->downloader()->download('https://drive.google.com/open?id=abcdefghijklmn', 'abcdefghijklmn');

        $this->assertTrue($item->isDownloaded());
        $this->assertSame(strlen($original), $item->sizeBytes);
    }
}
