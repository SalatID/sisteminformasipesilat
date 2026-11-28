<?php

namespace Tests\Unit\Notification\Media;

use App\Models\Attendance;
use App\Models\Unit;
use App\Services\Notification\AttendanceMessageBuilder;
use App\Services\Notification\AttendanceReportDispatcher;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 4: integrasi builder + dispatcher dengan media dokumentasi latihan.
 */
class AttendanceReportMediaTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const MP4 = 'AAAAAGZ0eXBpc29tAAAAAGlzb21pc28y';

    private string $relative = 'attendance_media_test_report';

    protected function setUp(): void
    {
        parent::setUp();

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
            'notifications.telegram.bot_token' => 'test-token',
            'notifications.telegram.chat_id' => '-100123',
            'notifications.telegram.timeout' => 5,
            'notifications.media.enabled' => true,
            'notifications.media.cache_path' => $this->relative,
            'notifications.media.max_files' => 5,
            'notifications.media.max_bytes' => 1024 * 1024,
            'notifications.media.max_total_bytes' => 25 * 1024 * 1024,
            'notifications.media.caption_max' => 1024,
            'notifications.media.timeout' => 5,
            'notifications.media.send_delay_ms' => 0,
        ]);

        // Unit test murni: jangan menyentuh database.
        Schema::shouldReceive('hasTable')->andReturn(false);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/'.$this->relative));
        parent::tearDown();
    }

    private function attendance(?string $images = null): Attendance
    {
        $unit = new Unit;
        $unit->setRawAttributes([
            'name' => 'SMK TI YPML',
            'training_hours_start' => '08:00',
            'training_hours_end' => '09:30',
        ], true);

        $attendance = new Attendance;
        $attendance->setRawAttributes([
            'old_member_cnt' => 10,
            'new_member_cnt' => 2,
            'attendance_date' => '2026-11-15 00:00:00',
            'created_at' => '2026-11-16 00:00:00',
            'attendance_image' => $images,
            'is_notif_send' => 0,
        ], true);
        $attendance->setRelation('unit', $unit);
        $attendance->setRelation('reportMaker', (object) ['name' => 'Sari']);
        $attendance->setRelation('attendanceDetails', collect());
        $attendance->exists = true;

        Attendance::flushEventListeners();
        Attendance::saving(fn () => false);

        return $attendance;
    }

    private function driveLink(string $id): string
    {
        return 'https://drive.google.com/open?id='.$id;
    }

    private function builder(): AttendanceMessageBuilder
    {
        return new AttendanceMessageBuilder(false, 0);
    }

    // ---------------------------------------------------------------- builder

    public function test_builder_shows_only_summary_when_all_media_sent(): void
    {
        $report = $this->builder()->buildAttendanceReport(
            $this->attendance($this->driveLink('aaaaaaaaaaaa')),
            false,
            false,
            [],
            'Dokumentasi: 1 foto',
        );

        $this->assertStringContainsString('Dokumentasi: 1 foto', $report['text']);
        $this->assertStringNotContainsString('*Foto Latihan*', $report['text']);
        $this->assertStringNotContainsString('drive.google.com', $report['text']);
    }

    public function test_builder_shows_fallback_links_plus_summary(): void
    {
        $link = 'https://contoh.test/besar.mp4';

        $report = $this->builder()->buildAttendanceReport(
            $this->attendance('https://contoh.test/1.jpg'),
            false,
            false,
            [$link],
            'Dokumentasi: 2 foto',
        );

        $this->assertStringContainsString('*Foto Latihan*', $report['text']);
        $this->assertStringContainsString($link, $report['text']);
        $this->assertStringNotContainsString('contoh.test/1.jpg', $report['text']);
        $this->assertStringContainsString('Dokumentasi: 2 foto', $report['text']);
    }

    public function test_builder_without_summary_and_no_links_says_tidak_ada(): void
    {
        $report = $this->builder()->buildAttendanceReport(
            $this->attendance(null),
            false,
            false,
            [],
            null,
        );

        $this->assertStringContainsString("*Foto Latihan*:\nTidak ada", $report['text']);
    }

    public function test_legacy_call_still_lists_all_links(): void
    {
        $report = $this->builder()->buildAttendanceReport(
            $this->attendance('https://contoh.test/1.jpg, https://contoh.test/2.jpg')
        );

        $this->assertStringContainsString('[Foto 1](https://contoh.test/1.jpg)', $report['text']);
        $this->assertStringContainsString('[Foto 2](https://contoh.test/2.jpg)', $report['text']);
    }

    // ------------------------------------------------------------- dispatcher

    public function test_photo_is_sent_as_media_with_caption(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::response(base64_decode(self::PNG), 200),
            'waha.test/*' => Http::response(['id' => 'x'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        $result = app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $this->assertTrue($result['success']);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sendImage')) {
                return false;
            }

            $caption = (string) ($request['caption'] ?? '');

            return $request['file']['mimetype'] === 'image/png'
                && str_contains($caption, 'Absensi Latihan')
                && str_contains($caption, 'Dokumentasi: 1 foto');
        });

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/sendText'));
    }

    public function test_video_is_sent_via_send_video(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::response(
                "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2".str_repeat("\x00", 32),
                200
            ),
            'waha.test/*' => Http::response(['id' => 'x'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        app(AttendanceReportDispatcher::class)->dispatch($attendance);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/sendVideo')
            && $r['convert'] === false);
    }

    public function test_long_text_is_sent_separately_before_media(): void
    {
        config(['notifications.media.caption_max' => 60]);

        Http::fake([
            'drive.google.com/*' => Http::response(base64_decode(self::PNG), 200),
            'waha.test/*' => Http::response(['id' => 'x'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        $result = app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $this->assertTrue($result['success']);

        $calls = [];
        Http::assertSent(function ($request) use (&$calls) {
            if (str_contains($request->url(), 'waha.test')) {
                $calls[] = str_contains($request->url(), '/api/sendText') ? 'text' : 'media';
            }

            return true;
        });

        $this->assertSame(['text', 'media'], $calls);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/sendImage')
            && ! isset($r['caption']));
    }

    public function test_failed_media_falls_back_to_link_text(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::response(base64_decode(self::PNG), 200),
            'waha.test/api/sendImage' => Http::response(['message' => 'nope'], 500),
            'waha.test/api/sendText' => Http::response(['id' => 'x'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        $result = app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $this->assertTrue($result['success']);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sendText')) {
                return false;
            }

            return str_contains((string) $request['text'], 'drive.google.com')
                && str_contains((string) $request['text'], 'Absensi Latihan');
        });
    }

    public function test_download_failure_keeps_link_in_text_and_sends_no_media(): void
    {
        Http::fake([
            'drive.google.com/*' => Http::response('denied', 403),
            'waha.test/*' => Http::response(['id' => 'x'], 200),
        ]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        $result = app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $this->assertTrue($result['success']);

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/sendImage'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/sendText')
            && str_contains((string) $r['text'], 'drive.google.com'));
    }

    public function test_telegram_uses_album_for_multiple_photos(): void
    {
        config(['notifications.providers' => ['telegram']]);

        Http::fake([
            'drive.google.com/*' => Http::response(base64_decode(self::PNG), 200),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $attendance = $this->attendance(
            $this->driveLink('aaaaaaaaaaaa').','.$this->driveLink('bbbbbbbbbbbb')
        );

        $result = app(AttendanceReportDispatcher::class)->dispatch($attendance);

        $this->assertTrue($result['success']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMediaGroup'));
    }

    public function test_media_disabled_keeps_legacy_link_list(): void
    {
        config(['notifications.media.enabled' => false]);

        Http::fake(['waha.test/*' => Http::response(['id' => 'x'], 200)]);

        $attendance = $this->attendance($this->driveLink('aaaaaaaaaaaa'));
        app(AttendanceReportDispatcher::class)->dispatch($attendance);

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/sendImage'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/sendText')
            && str_contains((string) $r['text'], 'drive.google.com/open?id='));
    }
}
