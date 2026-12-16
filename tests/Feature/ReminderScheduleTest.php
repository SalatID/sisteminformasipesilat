<?php

namespace Tests\Feature;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationException;
use App\Models\ScheduledNotificationRun;
use App\Services\Notification\Reminder\ReminderPlanner;
use App\Services\Notification\Reminder\ReminderRunner;
use App\Services\Notification\Schedule\CancelScheduleService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

class ReminderScheduleTest extends TestCase
{
    use UsesScheduledNotificationDatabase;

    /** @var array<int, array<string, mixed>> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareScheduledNotificationDatabase();

        config([
            'notifications.schedules.enabled' => true,
            'notifications.schedules.timezone' => 'Asia/Jakarta',
            'notifications.schedules.horizon_days' => 60,
            'notifications.schedules.grace_minutes' => 30,
            'notifications.schedules.max_attempts' => 3,
            'notifications.schedules.retry_delay_minutes' => 5,
            'notifications.schedules.runner_limit' => 100,
            'notifications.schedules.default_training_message' => "Pengingat {nama_jadwal}\n{hari}, {tanggal} {jam}\n{tempat}",
            'notifications.schedules.default_holiday_message' => "*Latihan Libur*\n\n{nama_jadwal}\n{hari}, {tanggal}\nAlasan: {alasan}",
            'notifications.schedules.default_change_message' => "*PERUBAHAN JADWAL*\n{hari}, {tanggal} {jam}\n{tempat}\n{catatan}",
            'notifications.test_mode' => false,
            'notifications.test_chat_id' => '6289654157132@c.us',
            'notifications.whatsapp.url' => 'https://waha.test',
            'notifications.whatsapp.api_key' => 'k',
            'notifications.whatsapp.session' => 'sessionsmi',
            'notifications.whatsapp.chat_id' => '120363000000000000@g.us',
            'notifications.whatsapp.timeout' => 5,
            'notifications.cancel_schedule.enabled' => true,
            'notifications.cancel_schedule.reason_min' => 3,
            'notifications.cancel_schedule.reason_max' => 255,
            'notifications.cancel_schedule.schedule_only_preview' => 3,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function schedule(array $overrides = [], array $offsets = [1440, 360]): ScheduledNotification
    {
        $schedule = ScheduledNotification::create(array_merge([
            'code' => 'TCFIR',
            'name' => 'TC Al Firdaus',
            'location' => 'Masjid Al Firdaus ( https://maps.app.goo.gl/abc )',
            'message' => "Jadwal Latihan\n{hari}, {tanggal}\n{jam} - {jam_selesai}\n{tempat}",
            'time' => '19:30:00',
            'end_time' => '21:30:00',
            'days_of_week' => [3],
            'start_date' => '2026-12-16',
            'end_date' => null,
            'is_active' => true,
        ], $overrides));

        $schedule->targets()->create([
            'chat_id' => '120363404437691633@g.us',
            'label' => 'Grup Al Firdaus',
            'sort_order' => 0,
        ]);

        foreach (array_values($offsets) as $index => $offset) {
            $schedule->reminders()->create([
                'offset_minutes' => $offset,
                'sort_order' => $index,
            ]);
        }

        return $schedule->fresh(['reminders', 'targets']);
    }

    private function planner(): ReminderPlanner
    {
        return app(ReminderPlanner::class);
    }

    private function runner(): ReminderRunner
    {
        return app(ReminderRunner::class);
    }

    private function fakeWaha(): void
    {
        $this->requests = [];

        Http::fake([
            'waha.test/*' => function ($request) {
                $this->requests[] = (array) $request->data();

                return Http::response(['key' => ['id' => '3EB0TEST'.count($this->requests)]], 201);
            },
        ]);
    }

    public function test_planner_creates_runs_per_reminder_and_training_date(): void
    {
        $schedule = $this->schedule([], [10080, 1440, 360]);

        $created = $this->planner()->plan($schedule);

        // 7 Rabu dalam horizon 60 hari (16 Des–27 Jan) × 3 pengingat = 21 run.
        $this->assertSame(21, $created);

        $runs = $schedule->runs()->orderBy('occurrence_at')->get();
        $this->assertSame('2026-12-09 19:30:00', $runs[0]->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 19:30:00', $runs[0]->activity_at->format('Y-m-d H:i:s'));
        $this->assertSame(10080, $runs[0]->offset_minutes);

        $times = $runs
            ->filter(fn ($run) => $run->activity_at->format('Y-m-d') === '2026-12-16')
            ->map(fn ($run) => $run->occurrence_at->format('Y-m-d H:i'))
            ->values()
            ->all();

        $this->assertSame(['2026-12-09 19:30', '2026-12-15 19:30', '2026-12-16 13:30'], $times);
    }

    public function test_planner_is_idempotent(): void
    {
        $schedule = $this->schedule();

        $this->planner()->plan($schedule);

        $this->assertSame(0, $this->planner()->plan($schedule));
        $this->assertSame(14, $schedule->runs()->count());
    }

    public function test_refresh_replaces_pending_when_days_change(): void
    {
        $schedule = $this->schedule();
        $this->planner()->plan($schedule);

        $schedule->update(['days_of_week' => [4]]);
        $this->planner()->refresh($schedule->fresh());

        $this->assertSame(0, $schedule->runs()->whereDate('activity_at', '2026-12-16')->count());
        $this->assertSame(2, $schedule->runs()->whereDate('activity_at', '2026-12-17')->count());
    }

    public function test_runner_sends_due_run_once_with_training_date_time_and_place(): void
    {
        $schedule = $this->schedule(['end_date' => '2026-12-16'], [360]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'Asia/Jakarta'));
        $this->planner()->plan($schedule);

        Carbon::setTestNow(Carbon::parse('2026-12-16 13:31:00', 'Asia/Jakarta'));
        $this->fakeWaha();

        $report = $this->runner()->run();

        $this->assertSame(1, $report['sent']);
        $this->assertCount(1, $this->requests);
        $this->assertSame('120363404437691633@g.us', $this->requests[0]['chatId']);
        $this->assertStringContainsString('Rabu, 16 Desember 2026', $this->requests[0]['text']);
        $this->assertStringContainsString('19:30 - 21:30', $this->requests[0]['text']);
        $this->assertStringContainsString('Masjid Al Firdaus', $this->requests[0]['text']);

        $run = $schedule->runs()->first();
        $this->assertSame(ScheduledNotificationRun::STATUS_SENT, $run->status);
        $this->assertNotNull($run->sent_at);
        $this->assertSame('3EB0TEST1', $run->provider_message_id);

        $this->assertSame(0, $this->runner()->run()['sent']);
    }

    public function test_runner_marks_late_run_as_missed_but_force_sends(): void
    {
        $schedule = $this->schedule(['end_date' => '2026-12-16'], [360]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'Asia/Jakarta'));
        $this->planner()->plan($schedule);

        Carbon::setTestNow(Carbon::parse('2026-12-16 15:00:00', 'Asia/Jakarta'));
        $this->fakeWaha();

        $report = $this->runner()->run();

        $this->assertSame(1, $report['missed']);
        $this->assertSame(0, $report['sent']);
        $this->assertSame(ScheduledNotificationRun::STATUS_MISSED, $schedule->runs()->first()->status);
        $this->assertCount(0, $this->requests);

        $forced = $this->runner()->run(['force' => true]);
        $this->assertSame(1, $forced['sent']);
    }

    public function test_changing_time_and_place_recomputes_pending_reminders(): void
    {
        $schedule = $this->schedule(['end_date' => '2026-12-16'], [360]);
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:00:00', 'Asia/Jakarta'));
        $this->planner()->plan($schedule);

        ScheduledNotificationException::create([
            'scheduled_notification_id' => $schedule->id,
            'activity_date' => '2026-12-16',
            'training_time' => '20:30:00',
            'location' => 'GOR Gondrong',
            'note' => 'hujan deras',
        ]);

        $this->planner()->refresh($schedule->fresh());

        $run = $schedule->runs()->first();
        $this->assertSame('2026-12-16 20:30:00', $run->activity_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 14:30:00', $run->occurrence_at->format('Y-m-d H:i:s'));

        Carbon::setTestNow(Carbon::parse('2026-12-16 14:31:00', 'Asia/Jakarta'));
        $this->fakeWaha();
        $this->runner()->run();

        $this->assertStringContainsString('20:30', $this->requests[0]['text']);
        $this->assertStringContainsString('GOR Gondrong', $this->requests[0]['text']);
    }

    public function test_changing_time_moves_reminder_out_of_past_and_is_not_sent(): void
    {
        $schedule = $this->schedule(['end_date' => '2026-12-16'], [360]);
        Carbon::setTestNow(Carbon::parse('2026-12-16 08:00:00', 'Asia/Jakarta'));
        $this->planner()->plan($schedule);

        // Jam dimundurkan → waktu kirim H-6 jam (12:30) sudah lewat dari sekarang.
        ScheduledNotificationException::create([
            'scheduled_notification_id' => $schedule->id,
            'activity_date' => '2026-12-16',
            'training_time' => '18:30:00',
            'note' => 'dimajukan',
        ]);

        $this->planner()->refresh($schedule->fresh());

        $run = $schedule->runs()->first();
        $this->assertSame('2026-12-16 12:30:00', $run->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame(ScheduledNotificationRun::STATUS_PENDING, $run->status);
    }

    public function test_cancel_date_cancels_all_reminders_and_announces_holiday(): void
    {
        $schedule = $this->schedule(['end_date' => '2026-12-16'], [1440, 360]);
        Carbon::setTestNow(Carbon::parse('2026-12-10 08:00:00', 'Asia/Jakarta'));
        $this->planner()->plan($schedule);
        $this->fakeWaha();

        $outcome = app(CancelScheduleService::class)->cancelDate(
            $schedule,
            CarbonImmutable::parse('2026-12-16', 'Asia/Jakarta'),
            'hujan deras',
            'admin@example.test',
        );

        $this->assertTrue($outcome->isCancelled());
        $this->assertTrue($outcome->announcementSent);
        $this->assertSame(0, $schedule->runs()->where('status', ScheduledNotificationRun::STATUS_PENDING)->count());

        $exception = $schedule->exceptions()->first();
        $this->assertNotNull($exception->cancelled_at);
        $this->assertNotNull($exception->announced_at);
        $this->assertSame('web', $exception->cancel_source);
        $this->assertStringContainsString('Latihan Libur', $this->requests[0]['text']);
        $this->assertStringContainsString('hujan deras', $this->requests[0]['text']);

        // Idempoten: panggilan kedua tidak mengirim pengumuman lagi.
        $second = app(CancelScheduleService::class)->cancelDate(
            $schedule,
            CarbonImmutable::parse('2026-12-16', 'Asia/Jakarta'),
            'hujan deras',
        );
        $this->assertSame('already', $second->status);
        $this->assertCount(1, $this->requests);
    }

    public function test_extra_date_creates_reminders_outside_pattern(): void
    {
        $schedule = $this->schedule();

        ScheduledNotificationException::create([
            'scheduled_notification_id' => $schedule->id,
            'activity_date' => '2026-12-17',
            'training_time' => '20:00:00',
            'is_extra' => true,
            'note' => 'pindah hari',
        ]);

        $this->planner()->refresh($schedule->fresh());

        $this->assertSame(2, $schedule->runs()->whereDate('activity_at', '2026-12-17')->count());
    }

    public function test_inactive_schedule_cancels_pending_runs(): void
    {
        $schedule = $this->schedule();
        $this->planner()->plan($schedule);

        $schedule->update(['is_active' => false]);
        $cancelled = $this->planner()->cancelPending($schedule->fresh(), 'jadwal dinonaktifkan');

        $this->assertGreaterThan(0, $cancelled);
        $this->assertSame(0, $schedule->runs()->where('status', ScheduledNotificationRun::STATUS_PENDING)->count());
    }

    public function test_test_mode_redirects_message_to_test_chat(): void
    {
        config([
            'notifications.test_mode' => true,
            'notifications.test_chat_id' => '628111111111@c.us',
        ]);

        $schedule = $this->schedule(['end_date' => '2026-12-16'], [360]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'Asia/Jakarta'));
        $this->planner()->plan($schedule);

        Carbon::setTestNow(Carbon::parse('2026-12-16 13:31:00', 'Asia/Jakarta'));
        $this->fakeWaha();
        $this->runner()->run();

        $this->assertSame('628111111111@c.us', $this->requests[0]['chatId']);
        $this->assertStringStartsWith('[TEST]', $this->requests[0]['text']);
    }
}
