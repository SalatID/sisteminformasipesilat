<?php

namespace Tests\Unit\Notification\Media;

use App\Services\Notification\Media\MediaCache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MediaCacheTest extends TestCase
{
    private string $relative = 'attendance_media_test_cache';

    protected function setUp(): void
    {
        parent::setUp();

        config(['notifications.media.cache_path' => $this->relative]);
        File::deleteDirectory(storage_path('app/'.$this->relative));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/'.$this->relative));
        parent::tearDown();
    }

    public function test_base_path_is_private_storage(): void
    {
        $this->assertSame(
            str_replace('\\', '/', storage_path('app/'.$this->relative)),
            (new MediaCache)->basePath()
        );
    }

    public function test_file_name_is_deterministic(): void
    {
        $cache = new MediaCache;

        $this->assertSame(sha1('abc').'.jpg', $cache->fileName('abc', 'jpg'));
        $this->assertSame(sha1('abc').'.jpg', $cache->fileName('abc', '.jpg'));
        $this->assertSame($cache->fileName('abc', 'jpg'), $cache->fileName('abc', 'jpg'));
        $this->assertNotSame($cache->fileName('abc', 'jpg'), $cache->fileName('abd', 'jpg'));
    }

    public function test_find_returns_existing_file_and_null_when_absent(): void
    {
        $cache = new MediaCache;
        $cache->ensureDirectory();

        $this->assertNull($cache->find('missing'));

        $path = $cache->pathFor('abc', 'png');
        file_put_contents($path, 'x');

        $this->assertSame($path, $cache->find('abc'));
    }

    public function test_relative_and_absolute_path_roundtrip(): void
    {
        $cache = new MediaCache;
        $absolute = $cache->pathFor('abc', 'mp4');

        $relative = $cache->relativePath($absolute);

        $this->assertSame($this->relative.'/'.sha1('abc').'.mp4', $relative);
        $this->assertSame($absolute, $cache->absolutePath($relative));
    }

    public function test_delete_removes_file(): void
    {
        $cache = new MediaCache;
        $cache->ensureDirectory();
        $path = $cache->pathFor('abc', 'jpg');
        file_put_contents($path, 'x');

        $this->assertTrue($cache->delete($path));
        $this->assertFileDoesNotExist($path);
        $this->assertFalse($cache->delete($path));
    }

    public function test_all_files_and_total_bytes(): void
    {
        $cache = new MediaCache;
        $cache->ensureDirectory();

        file_put_contents($cache->pathFor('a', 'jpg'), str_repeat('x', 10));
        file_put_contents($cache->pathFor('b', 'jpg'), str_repeat('x', 15));

        $this->assertCount(2, $cache->allFiles());
        $this->assertSame(25, $cache->totalBytes());
    }
}
