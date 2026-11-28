<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceMedia;
use App\Services\Notification\Media\MediaCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

/**
 * Fase 6: retensi cache media — terkirim 1 hari, gagal 7 hari.
 */
class CleanupAttendanceMediaTest extends TestCase
{
    use UsesScheduledNotificationDatabase;

    private string $relative = 'attendance_media_feature_cleanup';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareScheduledNotificationDatabase();

        File::deleteDirectory(storage_path('app/'.$this->relative));

        config([
            'notifications.media.cache_path' => $this->relative,
            'notifications.media.cache_sent_days' => 1,
            'notifications.media.cache_failed_days' => 7,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory(storage_path('app/'.$this->relative));

        parent::tearDown();
    }

    private function cache(): MediaCache
    {
        return app(MediaCache::class);
    }

    /**
     * Buat baris media beserta file cache-nya.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function media(string $driveId, array $attributes = []): AttendanceMedia
    {
        $cache = $this->cache();
        $cache->ensureDirectory();

        $path = $cache->pathFor($driveId, 'png');
        file_put_contents($path, 'x');

        $attendance = Attendance::create([
            'attendance_date' => '2026-11-27',
            'old_member_cnt' => 1,
            'new_member_cnt' => 0,
            'is_notif_send' => true,
        ]);

        return AttendanceMedia::create(array_merge([
            'attendance_id' => $attendance->id,
            'drive_file_id' => $driveId,
            'source_url' => 'https://drive.google.com/open?id='.$driveId,
            'kind' => 'image',
            'mime' => 'image/png',
            'size_bytes' => 1,
            'path' => $cache->relativePath($path),
            'status' => AttendanceMedia::STATUS_SENT,
            'sent_at' => now(),
        ], $attributes));
    }

    private function ageRow(AttendanceMedia $media, string $updatedAt): void
    {
        DB::table('attendance_media')->where('id', $media->id)->update(['updated_at' => $updatedAt]);
    }

    public function test_sent_media_older_than_one_day_is_removed(): void
    {
        $media = $this->media('aaaaaaaaaaaa', [
            'sent_at' => now()->subDays(2),
        ]);
        $this->ageRow($media, now()->subDays(2)->toDateTimeString());

        $path = $this->cache()->absolutePath($media->path);
        $this->assertFileExists($path);

        $this->artisan('attendance:media:cleanup')->assertSuccessful();

        $this->assertDatabaseMissing('attendance_media', ['id' => $media->id]);
        $this->assertFileDoesNotExist($path);
    }

    public function test_sent_media_within_one_day_is_kept(): void
    {
        $media = $this->media('bbbbbbbbbbbb', [
            'sent_at' => now()->subHours(3),
        ]);

        $this->artisan('attendance:media:cleanup')->assertSuccessful();

        $this->assertDatabaseHas('attendance_media', ['id' => $media->id]);
        $this->assertFileExists($this->cache()->absolutePath($media->path));
    }

    public function test_failed_media_older_than_seven_days_is_removed(): void
    {
        $media = $this->media('cccccccccccc', [
            'status' => AttendanceMedia::STATUS_FAILED,
            'sent_at' => null,
            'failed_at' => now()->subDays(8),
        ]);
        $this->ageRow($media, now()->subDays(8)->toDateTimeString());

        $path = $this->cache()->absolutePath($media->path);

        $this->artisan('attendance:media:cleanup')->assertSuccessful();

        $this->assertDatabaseMissing('attendance_media', ['id' => $media->id]);
        $this->assertFileDoesNotExist($path);
    }

    public function test_failed_media_within_seven_days_is_kept(): void
    {
        $media = $this->media('dddddddddddd', [
            'status' => AttendanceMedia::STATUS_FAILED,
            'sent_at' => null,
            'failed_at' => now()->subDays(2),
        ]);
        $this->ageRow($media, now()->subDays(2)->toDateTimeString());

        $this->artisan('attendance:media:cleanup')->assertSuccessful();

        $this->assertDatabaseHas('attendance_media', ['id' => $media->id]);
    }

    public function test_orphan_file_older_than_seven_days_is_removed(): void
    {
        $cache = $this->cache();
        $cache->ensureDirectory();

        $orphan = $cache->pathFor('eeeeeeeeeeee', 'png');
        file_put_contents($orphan, 'x');
        touch($orphan, now()->subDays(10)->getTimestamp());

        $fresh = $cache->pathFor('ffffffffffff', 'png');
        file_put_contents($fresh, 'x');
        touch($fresh, now()->getTimestamp());

        $this->artisan('attendance:media:cleanup')->assertSuccessful();

        $this->assertFileDoesNotExist($orphan);
        $this->assertFileExists($fresh);
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $media = $this->media('gggggggggggg', [
            'sent_at' => now()->subDays(5),
        ]);
        $this->ageRow($media, now()->subDays(5)->toDateTimeString());

        $path = $this->cache()->absolutePath($media->path);

        $this->artisan('attendance:media:cleanup', ['--dry-run' => true])->assertSuccessful();

        $this->assertDatabaseHas('attendance_media', ['id' => $media->id]);
        $this->assertFileExists($path);
    }
}
