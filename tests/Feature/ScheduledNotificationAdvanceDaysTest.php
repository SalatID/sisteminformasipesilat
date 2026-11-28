<?php

namespace Tests\Feature;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationRun;
use App\Services\Notification\Schedule\HolidayAnnouncer;
use App\Services\Notification\Schedule\MessageTemplate;
use App\Services\Notification\Schedule\OccurrenceCalculator;
use App\Services\Notification\Schedule\SchedulePlanner;
use App\Services\Notification\Schedule\ScheduleRunner;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

/**
 * Notifikasi dikirim H-N hari sebelum tanggal kegiatan.
 *
 * Skenario acuan: latihan Selasa 24 November 2026 pukul 12:00, jarak kirim
 * H-1 → pesan terkirim Senin 23 November 2026, isi pesan tetap menyebut
 * "24 November".
 */
class ScheduledNotificationAdvanceDaysTest extends TestCase
{
    use UsesScheduledNotificationDatabase;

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
            'notifications.schedules.default_holiday_message' => "*Latihan Libur*\n\n{nama_jadwal}\n{hari}, {tanggal}\n\nAlasan: {alasan}",
            'notifications.test_mode' => false,
            'notifications.test_chat_id' => '6289654157132@c.us',
            'notifications.whatsapp.url' => 'https://waha.test',
            'notifications.whatsapp.api_key' => 'k',
            'notifications.whatsapp.session' => 'sessionsmi',
            'notifications.whatsapp.chat_id' => '120363000000000000@g.us',
            'notifications.whatsapp.timeout' => 5,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-11-20 09:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function schedule(array $overrides = []): ScheduledNotification
    {
        return ScheduledNotification::create(array_merge([
            'code' => 'TCGOR',
            'name' => 'TC GOR Gondrong',
            'chat_id' => '120363404437691633@g.us',
            'chat_label' => 'Grup GOR Gondrong',
            'message' => "*Pengingat Latihan*\n\n{nama_jadwal}\n{hari}, {tanggal}",
            'holiday_message' => null,
            'frequency' => 'weekly',
            'time' => '12:00',
            'days_of_week' => [2],
            'monthly_mode' => null,
            'dates_of_month' => null,
            'weeks_of_month' => null,
            'start_date' => '2026-11-20',
            'end_date' => null,
            'advance_days' => 0,
            'is_active' => true,
        ], $overrides));
    }

    private function planner(): SchedulePlanner
    {
        return app(SchedulePlanner::class);
    }

    private function runner(): ScheduleRunner
    {
        return app(ScheduleRunner::class);
    }

    public function test_advance_days_defaults_to_zero_and_keeps_old_behaviour(): void
    {
        $schedule = $this->schedule();

        $this->assertSame(0, $schedule->advanceDays());
        $this->assertSame('Hari H', $schedule->advanceLabel());

        $this->planner()->plan($schedule);

        $run = $schedule->runs()->where('public_code', 'TCGOR-20261124')->firstOrFail();

        $this->assertSame('2026-11-24 12:00:00', $run->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-24 12:00:00', $run->activity_at->format('Y-m-d H:i:s'));
    }

    public function test_h_minus_one_schedules_run_the_day_before_activity(): void
    {
        $schedule = $this->schedule(['advance_days' => 1]);

        $this->assertSame('H-1', $schedule->advanceLabel());

        $this->planner()->plan($schedule);

        $run = $schedule->runs()->where('public_code', 'TCGOR-20261124')->firstOrFail();

        // Dikirim Senin 23 Nov, kegiatan Selasa 24 Nov.
        $this->assertSame('2026-11-23 12:00:00', $run->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-24 12:00:00', $run->activity_at->format('Y-m-d H:i:s'));
    }

    public function test_h_minus_seven_and_h_minus_two_are_supported(): void
    {
        // H-7: jadwal harian, kegiatan 27 Nov dikirim 20 Nov (H-7).
        $weekly = $this->schedule(['frequency' => 'daily', 'days_of_week' => [], 'start_date' => '2026-11-10', 'advance_days' => 7]);
        $this->planner()->plan($weekly);

        $run = $weekly->runs()->whereDate('activity_at', '2026-11-27')->firstOrFail();
        $this->assertSame('2026-11-20 12:00:00', $run->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-27 12:00:00', $run->activity_at->format('Y-m-d H:i:s'));
        $this->assertSame('H-7', $weekly->advanceLabel());

        // H-2: kegiatan Selasa 24 Nov dikirim Minggu 22 Nov.
        $second = $this->schedule(['code' => 'TCDUA', 'advance_days' => 2]);
        $this->planner()->plan($second);

        $run2 = $second->runs()->whereDate('activity_at', '2026-11-24')->firstOrFail();
        $this->assertSame('2026-11-22 12:00:00', $run2->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-24 12:00:00', $run2->activity_at->format('Y-m-d H:i:s'));
    }

    public function test_h_minus_seven_keeps_weekly_pattern_of_monday_evening_notice(): void
    {
        // Jadwal Senin, dikirim H-7: pengingat untuk latihan Senin 30 Nov jatuh
        // Senin 23 Nov (pekan sebelumnya). Latihan pertama (23 Nov / kirim
        // 16 Nov) tidak terjadwal karena jam kirimnya sudah lewat.
        $schedule = $this->schedule(['days_of_week' => [1], 'start_date' => '2026-11-16', 'advance_days' => 7]);
        $this->planner()->plan($schedule);

        $run = $schedule->runs()->whereDate('activity_at', '2026-11-30')->firstOrFail();
        $this->assertSame('2026-11-23 12:00:00', $run->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 12:00:00', $run->activity_at->format('Y-m-d H:i:s'));
    }

    public function test_activity_before_start_date_is_never_scheduled(): void
    {
        // Mulai 20 Nov + H-7: kegiatan sebelum tanggal mulai tidak dijadwalkan.
        $schedule = $this->schedule(['frequency' => 'daily', 'days_of_week' => [], 'advance_days' => 7]);
        $this->planner()->plan($schedule);

        $this->assertSame(0, $schedule->runs()->whereDate('activity_at', '<', '2026-11-20')->count());
        $this->assertGreaterThan(0, $schedule->runs()->count());
    }

    public function test_run_is_sent_on_delivery_day_but_message_shows_activity_date(): void
    {
        $schedule = $this->schedule(['advance_days' => 1]);
        $this->planner()->plan($schedule);

        // Hari kirim = Senin 23 Nov 12:00.
        Carbon::setTestNow(Carbon::parse('2026-11-23 12:00:00', 'Asia/Jakarta'));

        Http::fake(['waha.test/*' => Http::response(['id' => ['_serialized' => 'true_group_ADV001']], 201)]);

        $report = $this->runner()->run();

        $this->assertSame(1, $report['due']);
        $this->assertSame(1, $report['sent']);

        $run = $schedule->runs()->where('public_code', 'TCGOR-20261124')->firstOrFail();

        $this->assertStringContainsString('Selasa, 24 November 2026', (string) $run->message_snapshot);
        $this->assertStringNotContainsString('23 November', (string) $run->message_snapshot);
    }

    public function test_run_is_not_due_on_activity_day_when_h_minus_one(): void
    {
        $schedule = $this->schedule(['advance_days' => 1]);
        $this->planner()->plan($schedule);

        // Selasa 24 Nov = tanggal kegiatan; run sudah lewat lebih dari grace.
        Carbon::setTestNow(Carbon::parse('2026-11-24 12:00:00', 'Asia/Jakarta'));

        Http::fake(['waha.test/*' => Http::response(['id' => ['_serialized' => 'x']], 201)]);

        $report = $this->runner()->run();

        $this->assertSame(0, $report['due']);
        $this->assertSame(1, $report['missed']);
        Http::assertNothingSent();
    }

    public function test_changing_advance_days_replans_pending_runs(): void
    {
        $schedule = $this->schedule();
        $this->planner()->plan($schedule);

        $schedule->update(['advance_days' => 1]);
        $this->planner()->refresh($schedule->fresh());

        $pending = $schedule->fresh()->runs()
            ->where('status', ScheduledNotificationRun::STATUS_PENDING)
            ->whereDate('activity_at', '2026-11-24')
            ->get();

        $this->assertCount(1, $pending);
        $this->assertSame('2026-11-23 12:00:00', $pending->first()->occurrence_at->format('Y-m-d H:i:s'));

        // Pending lama pada tanggal kegiatan (24 Nov) tidak boleh ikut terkirim.
        $this->assertSame(0, $schedule->runs()
            ->where('status', ScheduledNotificationRun::STATUS_PENDING)
            ->where('occurrence_at', '2026-11-24 12:00:00')
            ->count());
    }

    public function test_holiday_announcement_uses_activity_date(): void
    {
        $schedule = $this->schedule([
            'advance_days' => 1,
            'holiday_message' => "*Latihan Libur*\n\n{nama_jadwal}\n{hari}, {tanggal}\n\nAlasan: {alasan}",
        ]);

        $this->planner()->plan($schedule);

        $run = $schedule->runs()->where('public_code', 'TCGOR-20261124')->firstOrFail();
        $run->update([
            'status' => ScheduledNotificationRun::STATUS_CANCELLED,
            'cancelled_at' => Carbon::now(),
            'cancel_reason' => 'lapangan banjir',
            'cancel_source' => 'webhook',
        ]);

        Http::fake(['waha.test/*' => Http::response(['id' => ['_serialized' => 'holiday_1']], 201)]);

        $result = app(HolidayAnnouncer::class)->announce($run->fresh(), 'lapangan banjir');

        $this->assertTrue($result->success);
        Http::assertSent(fn ($request) => str_contains($request->body(), '24 November 2026')
            && ! str_contains($request->body(), '23 November 2026'));
    }

    public function test_preview_sample_uses_activity_date_not_delivery_date(): void
    {
        $schedule = $this->schedule(['advance_days' => 2]);

        $template = app(MessageTemplate::class);
        $values = $template->sampleValues($schedule);

        $this->assertSame('24 November 2026', $values['tanggal']);
        $this->assertSame('Selasa', $values['hari']);

        // Tanggal kirim = 22 November lebih awal dari tanggal kegiatan.
        $calculator = new OccurrenceCalculator('Asia/Jakarta');
        $occurrences = $calculator->occurrencesFor($schedule, CarbonImmutable::parse('2026-11-20 09:00:00', 'Asia/Jakarta'));

        $this->assertSame('2026-11-22 12:00:00', $occurrences[0]->deliverAt->format('Y-m-d H:i:s'));
        $this->assertSame(2, $occurrences[0]->advanceDays());
    }

    public function test_once_schedule_can_be_delivered_on_a_past_style_start_date(): void
    {
        // Jadwal sekali: tanggal kegiatan 30 Nov, kirim H-7 = 23 Nov.
        $schedule = $this->schedule([
            'frequency' => 'once',
            'days_of_week' => [],
            'start_date' => '2026-11-30',
            'advance_days' => 7,
        ]);

        $this->assertSame(1, $this->planner()->plan($schedule));

        $run = $schedule->runs()->firstOrFail();
        $this->assertSame('2026-11-23 12:00:00', $run->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 12:00:00', $run->activity_at->format('Y-m-d H:i:s'));
        $this->assertSame('TCGOR-20261130', $run->public_code);
    }
}
