<?php

namespace Tests\Unit\Notification\Media;

use App\Models\Attendance;
use App\Services\Notification\Media\DriveLinkResolver;
use App\Services\Notification\Media\MediaCache;
use App\Services\Notification\Media\MediaDownloader;
use App\Services\Notification\Media\MediaResolver;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MediaResolverTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $relative = 'attendance_media_test_resolver';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'notifications.media.enabled' => true,
            'notifications.media.cache_path' => $this->relative,
            'notifications.media.max_files' => 5,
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

    private function resolver(): MediaResolver
    {
        return new MediaResolver(new DriveLinkResolver, new MediaDownloader(new DriveLinkResolver, new MediaCache));
    }

    private function attendance(?string $images): Attendance
    {
        $attendance = new Attendance;
        $attendance->setRawAttributes(['attendance_image' => $images], true);

        return $attendance;
    }

    private function driveLink(string $id): string
    {
        return 'https://drive.google.com/open?id='.$id;
    }

    public function test_disabled_returns_empty_and_no_http(): void
    {
        config(['notifications.media.enabled' => false]);
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200)]);

        $result = $this->resolver()->resolve($this->attendance($this->driveLink('aaaaaaaaaaaa')));

        $this->assertSame([], $result->items);
        $this->assertSame([], $result->links);
        Http::assertNothingSent();
    }

    public function test_no_images_returns_empty(): void
    {
        $result = $this->resolver()->resolve($this->attendance(null));

        $this->assertFalse($result->hasMedia());
        $this->assertSame([], $result->links);
    }

    public function test_two_photos_are_sendable_without_fallback_links(): void
    {
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200)]);

        $result = $this->resolver()->resolve($this->attendance(
            $this->driveLink('aaaaaaaaaaaa').', '.$this->driveLink('bbbbbbbbbbbb')
        ));

        $this->assertCount(2, $result->sendable());
        $this->assertSame([], $result->links);
        $this->assertSame(2, $result->photoCount());
        $this->assertSame(0, $result->videoCount());
        $this->assertSame('Dokumentasi: 2 foto', $result->summaryLine());
    }

    public function test_more_than_max_files_become_links(): void
    {
        config(['notifications.media.max_files' => 2]);
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200)]);

        $links = [];
        foreach (['aaaaaaaaaaaa', 'bbbbbbbbbbbb', 'cccccccccccc'] as $id) {
            $links[] = $this->driveLink($id);
        }

        $result = $this->resolver()->resolve($this->attendance(implode(',', $links)));

        $this->assertCount(2, $result->sendable());
        $this->assertSame([$links[2]], $result->links);
    }

    public function test_failed_download_becomes_link(): void
    {
        Http::fake(['*' => Http::response('denied', 403)]);

        $link = $this->driveLink('aaaaaaaaaaaa');
        $result = $this->resolver()->resolve($this->attendance($link));

        $this->assertFalse($result->hasMedia());
        $this->assertSame([$link], $result->links);
        $this->assertSame('failed', $result->items[0]->status);
    }

    public function test_non_drive_link_becomes_link_without_http(): void
    {
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200)]);

        $link = 'https://contoh.test/1.jpg';
        $result = $this->resolver()->resolve($this->attendance($link));

        $this->assertSame([$link], $result->links);
        $this->assertSame('skipped', $result->items[0]->status);
        Http::assertNothingSent();
    }

    public function test_total_size_limit_moves_rest_to_links(): void
    {
        $bytes = base64_decode(self::PNG);
        config([
            'notifications.media.max_total_bytes' => strlen($bytes) + 10,
        ]);

        Http::fake(['*' => Http::response($bytes, 200)]);

        $links = [$this->driveLink('aaaaaaaaaaaa'), $this->driveLink('bbbbbbbbbbbb')];
        $result = $this->resolver()->resolve($this->attendance(implode(',', $links)));

        $this->assertCount(1, $result->sendable());
        $this->assertSame([$links[1]], $result->links);
    }

    public function test_duplicate_drive_ids_are_collapsed(): void
    {
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200)]);

        $link = $this->driveLink('aaaaaaaaaaaa');
        $result = $this->resolver()->resolve($this->attendance($link.','.$link));

        $this->assertCount(1, $result->sendable());
        $this->assertSame([], $result->links);
    }

    public function test_summary_line_mentions_photo_and_video(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::sequence()
                ->push(base64_decode(self::PNG), 200)
                ->push("\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 32), 200),
        ]);

        $result = $this->resolver()->resolve($this->attendance(
            $this->driveLink('aaaaaaaaaaaa').','.$this->driveLink('bbbbbbbbbbbb')
        ));

        $this->assertSame(1, $result->photoCount());
        $this->assertSame(1, $result->videoCount());
        $this->assertSame('Dokumentasi: 1 foto dan 1 video', $result->summaryLine());
    }

    public function test_summary_line_video_only(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::sequence()
                ->push("\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 32), 200)
                ->push("\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 32), 200),
        ]);

        $result = $this->resolver()->resolve($this->attendance(
            $this->driveLink('aaaaaaaaaaaa').','.$this->driveLink('bbbbbbbbbbbb')
        ));

        $this->assertSame(0, $result->photoCount());
        $this->assertSame(2, $result->videoCount());
        $this->assertSame('Dokumentasi: 2 video', $result->summaryLine());
    }

    public function test_summary_line_is_null_without_media(): void
    {
        $result = $this->resolver()->resolve($this->attendance(null));

        $this->assertNull($result->summaryLine());
    }
}
