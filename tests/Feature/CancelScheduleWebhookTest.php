<?php

namespace Tests\Feature;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationRun;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

class CancelScheduleWebhookTest extends TestCase
{
    use UsesScheduledNotificationDatabase;

    private const SECRET = 'rahasia-webhook';

    /** @var array<int, array<string, mixed>> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareScheduledNotificationDatabase();

        config([
            'notifications.providers' => ['whatsapp'],
            'notifications.test_mode' => false,
            'notifications.reply.enabled' => true,
            'notifications.reply.allowed_users' => ['6289654157132'],
            'notifications.reply.reason_max' => 255,
            'notifications.cancel_schedule.enabled' => true,
            'notifications.cancel_schedule.reason_min' => 3,
            'notifications.cancel_schedule.reason_max' => 255,
            'notifications.cancel_schedule.schedule_only_preview' => 3,
            'notifications.schedules.timezone' => 'Asia/Jakarta',
            'notifications.schedules.horizon_days' => 60,
            'notifications.schedules.default_holiday_message' => "*Latihan Libur*\n\n{nama_jadwal}\n{hari}, {tanggal}\nAlasan: {alasan}",
            'notifications.whatsapp.url' => 'https://waha.test',
            'notifications.whatsapp.api_key' => 'k',
            'notifications.whatsapp.session' => 'sessionsmi',
            'notifications.whatsapp.chat_id' => '120363000000000000@g.us',
            'notifications.whatsapp.webhook_secret' => self::SECRET,
            'notifications.whatsapp.webhook_hmac_key' => '',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function schedule(): ScheduledNotification
    {
        $schedule = ScheduledNotification::create([
            'code' => 'TCFIR',
            'name' => 'TC Al Firdaus',
            'location' => 'Masjid Al Firdaus',
            'message' => 'Latihan {hari}, {tanggal} {jam}',
            'time' => '19:30:00',
            'days_of_week' => [3],
            'start_date' => '2026-12-01',
            'is_active' => true,
        ]);

        $schedule->targets()->create([
            'chat_id' => '120363404437691633@g.us',
            'label' => 'Grup Al Firdaus',
            'sort_order' => 0,
        ]);

        $schedule->reminders()->create(['offset_minutes' => 360, 'sort_order' => 0]);

        return $schedule->fresh(['reminders', 'targets']);
    }

    private function makeRun(ScheduledNotification $schedule): ScheduledNotificationRun
    {
        return ScheduledNotificationRun::create([
            'scheduled_notification_id' => $schedule->id,
            'reminder_id' => $schedule->reminders->first()->id,
            'offset_minutes' => 360,
            'occurrence_at' => '2026-12-16 13:30:00',
            'activity_at' => '2026-12-16 19:30:00',
            'status' => ScheduledNotificationRun::STATUS_SENT,
            'sent_at' => '2026-12-16 13:30:00',
            'provider_message_id' => '3EB0REPLYTOKEN'.random_int(1000, 9999),
        ]);
    }

    private function makePendingRun(ScheduledNotification $schedule): ScheduledNotificationRun
    {
        return ScheduledNotificationRun::create([
            'scheduled_notification_id' => $schedule->id,
            'reminder_id' => $schedule->reminders()->create(['offset_minutes' => 1440, 'sort_order' => 1])->id,
            'offset_minutes' => 1440,
            'occurrence_at' => '2026-12-15 19:30:00',
            'activity_at' => '2026-12-16 19:30:00',
            'status' => ScheduledNotificationRun::STATUS_PENDING,
        ]);
    }

    private function fakeWaha(): void
    {
        $this->requests = [];

        Http::fake([
            'waha.test/*' => function ($request) {
                $this->requests[] = (array) $request->data();

                return Http::response(['key' => ['id' => 'ann_'.count($this->requests)]], 201);
            },
        ]);
    }

    private function payload(array $overrides = []): array
    {
        $message = array_merge([
            'id' => 'false_120363404437691633@g.us_'.uniqid('', true),
            'from' => '120363404437691633@g.us',
            'fromMe' => false,
            'participant' => '6289654157132@c.us',
            'body' => "/cancel-schedule\nAlasan : hujan deras",
            'replyTo' => ['id' => '3EB0UNKNOWN', 'body' => 'Pengingat'],
        ], $overrides);

        return [
            'event' => 'message',
            'session' => 'sessionsmi',
            'engine' => 'NOWEB',
            'payload' => $message,
        ];
    }

    private function postWebhook(array $payload)
    {
        return $this->postJson('/api/whatsapp/webhook/'.self::SECRET, $payload);
    }

    public function test_code_cancels_date_and_sends_holiday_announcement(): void
    {
        $schedule = $this->schedule();
        $run = $this->makeRun($schedule);
        $pending = $this->makePendingRun($schedule);
        $this->fakeWaha();

        $this->postWebhook($this->payload([
            'body' => "/cancel-schedule TCFIR-20261216\nAlasan : hujan deras",
        ]))
            ->assertOk()
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('detail', 'TCFIR-20261216');

        // Pengingat yang belum terkirim dibatalkan; riwayat yang sudah terkirim tetap.
        $this->assertSame(ScheduledNotificationRun::STATUS_SENT, $run->fresh()->status);
        $this->assertSame(ScheduledNotificationRun::STATUS_CANCELLED, $pending->fresh()->status);

        $exception = $schedule->exceptions()->first();
        $this->assertNotNull($exception);
        $this->assertNotNull($exception->cancelled_at);
        $this->assertNotNull($exception->announced_at);
        $this->assertSame('webhook', $exception->cancel_source);
        $this->assertSame('6289654157132@c.us', $exception->cancelled_by);

        $this->assertCount(2, $this->requests, 'pengumuman libur + balasan konfirmasi');
        $this->assertStringContainsString('Latihan Libur', $this->requests[0]['text']);
        $this->assertStringContainsString('Rabu, 16 Desember 2026', $this->requests[0]['text']);
        $this->assertStringContainsString('Sudah saya batalkan', $this->requests[1]['text']);
    }

    public function test_reply_to_bot_message_cancels_that_date(): void
    {
        $schedule = $this->schedule();
        $run = $this->makeRun($schedule);
        $pending = $this->makePendingRun($schedule);
        $this->fakeWaha();

        $this->postWebhook($this->payload([
            'replyTo' => ['id' => $run->provider_message_id, 'body' => 'Pengingat'],
        ]))
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->assertSame(ScheduledNotificationRun::STATUS_CANCELLED, $pending->fresh()->status);
        $this->assertNotNull($schedule->exceptions()->first()?->cancelled_at);
    }

    public function test_code_without_date_lists_nearest_dates(): void
    {
        $this->schedule();
        $this->fakeWaha();

        $this->postWebhook($this->payload([
            'body' => "/cancel-schedule TCFIR\nAlasan : hujan deras",
        ]))
            ->assertOk()
            ->assertJsonPath('status', 'schedule_only');

        $this->assertStringContainsString('TCFIR-20261216', $this->requests[0]['text']);
    }

    public function test_unauthorized_sender_is_rejected(): void
    {
        $schedule = $this->schedule();
        $run = $this->makeRun($schedule);
        $this->fakeWaha();

        $this->postWebhook($this->payload([
            'participant' => '6280000000000@c.us',
            'body' => "/cancel-schedule TCFIR-20261216\nAlasan : hujan deras",
        ]))
            ->assertOk()
            ->assertJsonPath('status', 'unauthorized');

        $this->assertSame(ScheduledNotificationRun::STATUS_SENT, $run->fresh()->status);
    }

    public function test_unknown_code_is_rejected(): void
    {
        $this->schedule();
        $this->fakeWaha();

        $this->postWebhook($this->payload([
            'body' => "/cancel-schedule TIDAKADA-20261216\nAlasan : hujan deras",
        ]))->assertOk();

        $this->assertStringContainsString('tidak ditemukan', $this->requests[0]['text']);
    }

    public function test_already_cancelled_date_is_idempotent(): void
    {
        $schedule = $this->schedule();
        $this->makeRun($schedule);
        $this->fakeWaha();

        $body = "/cancel-schedule TCFIR-20261216\nAlasan : hujan deras";

        $this->postWebhook($this->payload(['body' => $body]))->assertOk();
        $sentFirst = count($this->requests);

        $this->postWebhook($this->payload(['body' => $body]))
            ->assertOk()
            ->assertJsonPath('status', 'cancel_rejected')
            ->assertJsonPath('detail', 'already');

        $this->assertCount($sentFirst + 1, $this->requests);
        $this->assertStringContainsString('sudah dibatalkan', $this->requests[$sentFirst]['text']);
    }

    public function test_free_text_is_ignored(): void
    {
        $this->schedule();
        $this->fakeWaha();

        $this->postWebhook($this->payload(['body' => 'halo semuanya']))
            ->assertOk()
            ->assertJsonPath('ignored', 'not_a_command');

        $this->assertCount(0, $this->requests);
    }
}
