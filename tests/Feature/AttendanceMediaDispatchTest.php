<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceMedia;
use App\Models\User;
use App\Services\Notification\AttendanceReportDispatcher;
use App\Services\Notification\Media\MediaCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

/**
 * Fase 6: bukti end-to-end bahwa dokumentasi latihan dikirim sebagai media
 * dan statusnya tercatat di tabel `attendance_media`.
 */
class AttendanceMediaDispatchTest extends TestCase
{
    use UsesScheduledNotificationDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $relative = 'attendance_media_feature';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareScheduledNotificationDatabase();

        File::deleteDirectory(storage_path('app/'.$this->relative));

        config([
            'notifications.providers' => ['whatsapp'],
            'notifications.test_mode' => false,
            'notifications.mention.enabled' => false,
            'notifications.send_delay_seconds' => 0,
            'notifications.whatsapp.url' => 'https://waha.test',
            'notifications.whatsapp.api_key' => 'k',
            'notifications.whatsapp.session' => 'sessionsmi',
            'notifications.whatsapp.chat_id' => '120363@g.us',
            'notifications.whatsapp.timeout' => 5,
            'notifications.media.enabled' => true,
            'notifications.media.cache_path' => $this->relative,
            'notifications.media.max_files' => 5,
            'notifications.media.max_bytes' => 1024 * 1024,
            'notifications.media.max_total_bytes' => 25 * 1024 * 1024,
            'notifications.media.caption_max' => 1024,
            'notifications.media.timeout' => 5,
            'notifications.media.send_delay_ms' => 0,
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

    private function attendance(string $images): Attendance
    {
        $attendance = Attendance::create([
            'attendance_date' => '2026-11-27',
            'old_member_cnt' => 12,
            'new_member_cnt' => 3,
            'attendance_image' => $images,
            'is_notif_send' => false,
        ]);

        $attendance->setRelation('unit', null);
        $attendance->setRelation('reportMaker', null);
        $attendance->setRelation('attendanceDetails', collect());

        return $attendance;
    }

    private function driveLink(string $id): string
    {
        return 'https://drive.google.com/open?id='.$id;
    }

    public function test_photo_is_downloaded_sent_and_recorded_as_sent(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::response(base64_decode(self::PNG), 200),
            'waha.test/*' => Http::response(['id' => 'msg-1'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));

        $result = app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $this->assertTrue($result['success']);

        $media = AttendanceMedia::where('attendance_id', $attendance->id)->get();

        $this->assertCount(1, $media);
        $this->assertSame('sent', $media[0]->status);
        $this->assertSame('image', $media[0]->kind);
        $this->assertSame('image/png', $media[0]->mime);
        $this->assertSame(['whatsapp'], $media[0]->sent_channels);
        $this->assertNotNull($media[0]->sent_at);
        $this->assertFileExists(storage_path('app/'.$media[0]->path));

        $this->assertTrue((bool) $attendance->fresh()->is_notif_send);
        $this->assertSame(['whatsapp'], $attendance->fresh()->notif_sent_channels);
    }

    public function test_download_failure_is_recorded_as_failed(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::response('denied', 403),
            'waha.test/*' => Http::response(['id' => 'msg-1'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));

        app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $media = AttendanceMedia::where('attendance_id', $attendance->id)->first();

        $this->assertNotNull($media);
        $this->assertSame('failed', $media->status);
        $this->assertNotNull($media->failed_at);
        $this->assertNull($media->path);
    }

    public function test_media_file_is_served_only_to_authenticated_users(): void
    {
        $cache = app(MediaCache::class);
        $cache->ensureDirectory();
        $path = $cache->pathFor('aaaaaaaaaaaa', 'png');
        file_put_contents($path, base64_decode(self::PNG));

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        $media = AttendanceMedia::create([
            'attendance_id' => $attendance->id,
            'drive_file_id' => 'aaaaaaaaaaaa',
            'source_url' => $this->driveLink('aaaaaaaaaaaa'),
            'kind' => 'image',
            'mime' => 'image/png',
            'size_bytes' => strlen(base64_decode(self::PNG)),
            'path' => $cache->relativePath($path),
            'status' => AttendanceMedia::STATUS_DOWNLOADED,
        ]);

        $this->get(route('attendance.media.show', $media))->assertRedirect(route('login'));

        $user = User::create([
            'fullname' => 'Admin Uji',
            'email' => 'admin'.uniqid().'@example.test',
            'password' => bcrypt('secret'),
        ]);

        $this->actingAs($user)
            ->get(route('attendance.media.show', $media))
            ->assertOk();
    }

    public function test_missing_media_file_returns_404(): void
    {
        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        $media = AttendanceMedia::create([
            'attendance_id' => $attendance->id,
            'drive_file_id' => 'aaaaaaaaaaaa',
            'source_url' => $this->driveLink('aaaaaaaaaaaa'),
            'path' => $this->relative.'/tidak-ada.png',
            'status' => AttendanceMedia::STATUS_DOWNLOADED,
        ]);

        $user = User::create([
            'fullname' => 'Admin Uji',
            'email' => 'admin'.uniqid().'@example.test',
            'password' => bcrypt('secret'),
        ]);

        $this->actingAs($user)
            ->get(route('attendance.media.show', $media))
            ->assertNotFound();
    }
}
