<?php

namespace Tests\Feature;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationRun;
use App\Models\User;
use Carbon\Carbon;
use Tests\Concerns\UsesScheduledNotificationDatabase;
use Tests\TestCase;

class ReminderScheduleCrudTest extends TestCase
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
            'notifications.schedules.default_training_message' => 'Pengingat {hari}, {tanggal}',
            'notifications.schedules.default_holiday_message' => 'Libur {tanggal}',
            'notifications.schedules.default_change_message' => 'Perubahan {tanggal}',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

        $this->actingAs(User::query()->create([
            'fullname' => 'Admin Uji',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'TC Al Firdaus',
            'location' => 'Masjid Al Firdaus',
            'message' => 'Latihan {hari}, {tanggal} pukul {jam} di {tempat}',
            'time' => '19:30',
            'end_time' => '21:30',
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
            'days_of_week' => [],
            'reminders' => [
                ['value' => 1, 'unit' => 'day'],
                ['value' => 6, 'unit' => 'hour'],
            ],
            'targets' => [
                ['chat_id' => '120363404437691633@g.us', 'label' => 'Grup Al Firdaus'],
            ],
            'is_active' => 1,
        ], $overrides);
    }

    public function test_create_page_loads(): void
    {
        $this->get(route('scheduled-notification.create'))->assertOk();
    }

    public function test_store_requires_target_and_known_variables(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload([
            'targets' => [['chat_id' => '', 'label' => '']],
            'message' => 'Halo {pelatih}',
        ]))
            ->assertSessionHasErrors(['targets', 'message']);

        $this->assertSame(0, ScheduledNotification::query()->count());
    }

    public function test_store_creates_schedule_reminders_and_runs(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload())
            ->assertRedirect();

        $schedule = ScheduledNotification::query()->with(['reminders', 'targets'])->first();
        $this->assertNotNull($schedule);
        $this->assertSame('TC Al Firdaus', $schedule->name);
        $this->assertCount(2, $schedule->reminders);
        $this->assertCount(1, $schedule->targets);

        $runs = $schedule->runs()->orderBy('occurrence_at')->get();
        $this->assertCount(2, $runs);
        $this->assertSame('2026-12-15 19:30:00', $runs[0]->occurrence_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 13:30:00', $runs[1]->occurrence_at->format('Y-m-d H:i:s'));
    }

    public function test_weekly_schedule_allows_multiple_days(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload([
            'start_date' => '2026-12-16',
            'end_date' => null,
            'days_of_week' => [3, 6],
            'reminders' => [['value' => 1, 'unit' => 'day']],
        ]))->assertRedirect();

        $schedule = ScheduledNotification::query()->first();
        $this->assertSame([3, 6], $schedule->days_of_week);
        $this->assertGreaterThan(1, $schedule->runs()->count());
    }

    public function test_weekly_schedule_requires_days(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload([
            'start_date' => '2026-12-16',
            'end_date' => null,
            'days_of_week' => [],
        ]))->assertSessionHasErrors('days_of_week');
    }

    public function test_update_replaces_reminders_and_keeps_code(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload());
        $schedule = ScheduledNotification::query()->first();
        $code = $schedule->code;

        $this->put(route('scheduled-notification.update', $schedule->id), $this->payload([
            'name' => 'TC Al Firdaus Baru',
            'reminders' => [['value' => 7, 'unit' => 'day']],
        ]))->assertRedirect();

        $schedule->refresh();
        $this->assertSame($code, $schedule->code);
        $this->assertSame('TC Al Firdaus Baru', $schedule->name);
        $this->assertSame([10080], $schedule->reminders()->pluck('offset_minutes')->all());
        $this->assertSame(1, $schedule->runs()->where('status', ScheduledNotificationRun::STATUS_PENDING)->count());
    }

    public function test_toggle_inactive_cancels_pending_and_active_replans(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload(['end_date' => null, 'days_of_week' => [3]]));
        $schedule = ScheduledNotification::query()->first();

        $this->post(route('scheduled-notification.toggle', $schedule->id))->assertRedirect();
        $this->assertFalse($schedule->fresh()->is_active);
        $this->assertSame(0, $schedule->runs()->where('status', ScheduledNotificationRun::STATUS_PENDING)->count());

        $this->post(route('scheduled-notification.toggle', $schedule->id))->assertRedirect();
        $this->assertTrue($schedule->fresh()->is_active);
        $this->assertGreaterThan(0, $schedule->runs()->where('status', ScheduledNotificationRun::STATUS_PENDING)->count());
    }

    public function test_show_page_lists_training_dates(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload());
        $schedule = ScheduledNotification::query()->first();

        $this->get(route('scheduled-notification.show', $schedule->id))
            ->assertOk()
            ->assertSee('Rabu, 16 Desember 2026')
            ->assertSee('19:30 – 21:30')
            ->assertSee('H-6 jam');
    }

    public function test_passed_reminder_can_be_sent_now_from_detail_page(): void
    {
        config(['notifications.whatsapp.url' => 'https://waha.test']);
        \Illuminate\Support\Facades\Http::fake([
            'waha.test/*' => \Illuminate\Support\Facades\Http::response(['key' => ['id' => '3EB0NOW']], 201),
        ]);

        // Jam latihan 19:30, pengingat 1 menit → waktu kirim 19:29 sudah lewat.
        Carbon::setTestNow(Carbon::parse('2026-12-16 19:40:00', 'Asia/Jakarta'));

        $this->post(route('scheduled-notification.store'), $this->payload([
            'reminders' => [['value' => 1, 'unit' => 'minute']],
        ]))->assertRedirect();

        $schedule = ScheduledNotification::query()->first();
        $reminder = $schedule->reminders()->first();

        // Planner tidak membuat run karena waktu kirim sudah lewat.
        $this->assertSame(0, $schedule->runs()->count());

        $this->get(route('scheduled-notification.show', $schedule->id))
            ->assertOk()
            ->assertSee('Terlewat');

        $this->post(route('scheduled-notification.send-now', [$schedule->id, '2026-12-16', $reminder->id]))
            ->assertRedirect();

        $run = $schedule->runs()->first();
        $this->assertNotNull($run);
        $this->assertSame(ScheduledNotificationRun::STATUS_SENT, $run->status);
        $this->assertSame('3EB0NOW', $run->provider_message_id);
    }

    public function test_custom_holiday_message_is_used_when_cancelling(): void
    {
        $captured = [];

        \Illuminate\Support\Facades\Http::fake([
            'waha.test/*' => function ($request) use (&$captured) {
                $captured[] = (array) $request->data();

                return \Illuminate\Support\Facades\Http::response(['key' => ['id' => 'ann_1']], 201);
            },
        ]);
        config(['notifications.whatsapp.url' => 'https://waha.test']);

        $this->post(route('scheduled-notification.store'), $this->payload([
            'holiday_message' => 'MOHON MAAF {nama_jadwal} LIBUR {tanggal}. Alasan: {alasan}',
        ]))->assertRedirect();

        $schedule = ScheduledNotification::query()->first();
        $this->assertSame(
            'MOHON MAAF {nama_jadwal} LIBUR {tanggal}. Alasan: {alasan}',
            $schedule->holiday_message,
        );

        $this->post(route('scheduled-notification.cancel-date', [$schedule->id, '2026-12-16']), [
            'reason' => 'hujan deras',
            'announce' => 1,
        ])->assertRedirect();

        $this->assertNotEmpty($captured);
        $this->assertStringContainsString('MOHON MAAF TC Al Firdaus LIBUR 16 Desember 2026', $captured[0]['text']);
        $this->assertStringContainsString('Alasan: hujan deras', $captured[0]['text']);
    }

    public function test_cancel_date_action_marks_all_reminders_cancelled(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'waha.test/*' => \Illuminate\Support\Facades\Http::response(['key' => ['id' => 'ann_1']], 201),
        ]);
        config(['notifications.whatsapp.url' => 'https://waha.test']);

        $this->post(route('scheduled-notification.store'), $this->payload());
        $schedule = ScheduledNotification::query()->first();

        $this->post(route('scheduled-notification.cancel-date', [$schedule->id, '2026-12-16']), [
            'reason' => 'hujan deras',
            'announce' => 1,
        ])->assertRedirect();

        $this->assertSame(0, $schedule->runs()->where('status', ScheduledNotificationRun::STATUS_PENDING)->count());
        $this->assertNotNull($schedule->exceptions()->first()?->cancelled_at);
    }

    public function test_change_date_action_recomputes_reminders(): void
    {
        $this->post(route('scheduled-notification.store'), $this->payload());
        $schedule = ScheduledNotification::query()->first();

        $this->post(route('scheduled-notification.change-date', [$schedule->id, '2026-12-16']), [
            'time' => '20:30',
            'location' => 'GOR Gondrong',
            'note' => 'hujan deras',
        ])->assertRedirect();

        $run = $schedule->runs()->where('offset_minutes', 360)->first();
        $this->assertSame('2026-12-16 20:30:00', $run->activity_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 14:30:00', $run->occurrence_at->format('Y-m-d H:i:s'));
    }
}
