<?php

namespace Tests\Unit\Notification\Reminder;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationException;
use App\Models\ScheduledNotificationReminder;
use App\Services\Notification\Reminder\ReminderCalculator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ReminderCalculatorTest extends TestCase
{
    private function calculator(): ReminderCalculator
    {
        return new ReminderCalculator('Asia/Jakarta');
    }

    private function schedule(array $attributes = [], array $exceptions = [], array $offsets = []): ScheduledNotification
    {
        $schedule = new ScheduledNotification(array_merge([
            'name' => 'TC Al Firdaus',
            'location' => 'Masjid Al Firdaus',
            'time' => '19:30:00',
            'end_time' => '21:30:00',
            'days_of_week' => [3],
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-30',
            'message' => 'Pesan {hari}, {tanggal}',
            'is_active' => true,
        ], $attributes));

        $schedule->setRelation('exceptions', collect($exceptions));

        $reminders = collect($offsets)->values()->map(fn ($offset, $index) => (new ScheduledNotificationReminder)->forceFill([
            'id' => 'reminder-'.$index,
            'scheduled_notification_id' => 'schedule-1',
            'offset_minutes' => $offset,
            'sort_order' => $index,
        ]));

        $schedule->setRelation('reminders', $reminders);

        return $schedule;
    }

    private function exception(array $attributes): ScheduledNotificationException
    {
        return (new ScheduledNotificationException)->forceFill($attributes);
    }

    private function dates(ScheduledNotification $schedule, string $now = '2026-12-01 08:00'): array
    {
        return array_map(
            fn (array $row) => $row['date']->format('Y-m-d').' '.$row['time'],
            $this->calculator()->trainingDates(
                $schedule,
                CarbonImmutable::parse($now, 'Asia/Jakarta'),
                60,
            ),
        );
    }

    public function test_weekly_dates_follow_selected_days_and_range(): void
    {
        $this->assertSame([
            '2026-12-16 19:30',
            '2026-12-23 19:30',
            '2026-12-30 19:30',
        ], $this->dates($this->schedule()));
    }

    public function test_single_day_range_ignores_day_filter(): void
    {
        $schedule = $this->schedule([
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
            'days_of_week' => [1],
        ]);

        $this->assertSame(['2026-12-16 19:30'], $this->dates($schedule));
    }

    public function test_exception_overrides_time_for_one_date(): void
    {
        $schedule = $this->schedule([], [
            $this->exception([
                'scheduled_notification_id' => 'schedule-1',
                'activity_date' => '2026-12-23',
                'training_time' => '20:30:00',
                'location' => 'GOR Gondrong',
            ]),
        ]);

        $this->assertSame([
            '2026-12-16 19:30',
            '2026-12-23 20:30',
            '2026-12-30 19:30',
        ], $this->dates($schedule));
    }

    public function test_cancelled_date_is_removed(): void
    {
        $schedule = $this->schedule([], [
            $this->exception([
                'scheduled_notification_id' => 'schedule-1',
                'activity_date' => '2026-12-23',
                'cancelled_at' => '2026-12-20 10:00:00',
            ]),
        ]);

        $this->assertSame([
            '2026-12-16 19:30',
            '2026-12-30 19:30',
        ], $this->dates($schedule));
    }

    public function test_extra_date_is_added_outside_pattern(): void
    {
        $schedule = $this->schedule([], [
            $this->exception([
                'scheduled_notification_id' => 'schedule-1',
                'activity_date' => '2026-12-17',
                'training_time' => '20:00:00',
                'is_extra' => true,
            ]),
        ]);

        $this->assertSame([
            '2026-12-16 19:30',
            '2026-12-17 20:00',
            '2026-12-23 19:30',
            '2026-12-30 19:30',
        ], $this->dates($schedule));
    }

    public function test_occurrences_use_reminder_offsets_against_training_time(): void
    {
        $schedule = $this->schedule([
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
        ], [], [10080, 1440, 360]);

        $occurrences = $this->calculator()->occurrences(
            $schedule,
            CarbonImmutable::parse('2026-12-01 08:00', 'Asia/Jakarta'),
            60,
        );

        $this->assertCount(3, $occurrences);
        $this->assertSame('2026-12-16 19:30', $occurrences[0]->activityAt->format('Y-m-d H:i'));
        $this->assertSame('2026-12-09 19:30', $occurrences[0]->deliverAt->format('Y-m-d H:i'));
        $this->assertSame('2026-12-15 19:30', $occurrences[1]->deliverAt->format('Y-m-d H:i'));
        $this->assertSame('2026-12-16 13:30', $occurrences[2]->deliverAt->format('Y-m-d H:i'));
        $this->assertSame([10080, 1440, 360], array_map(fn ($o) => $o->offsetMinutes, $occurrences));
    }

    public function test_occurrences_whose_send_time_passed_are_skipped(): void
    {
        $schedule = $this->schedule([
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
        ], [], [1440, 360]);

        $occurrences = $this->calculator()->occurrences(
            $schedule,
            CarbonImmutable::parse('2026-12-16 14:00', 'Asia/Jakarta'),
            1,
        );

        $this->assertSame([], $occurrences);
    }

    public function test_occurrences_follow_exception_time(): void
    {
        $schedule = $this->schedule([
            'start_date' => '2026-12-16',
            'end_date' => '2026-12-16',
        ], [
            $this->exception([
                'scheduled_notification_id' => 'schedule-1',
                'activity_date' => '2026-12-16',
                'training_time' => '20:30:00',
            ]),
        ], [360]);

        $occurrences = $this->calculator()->occurrences(
            $schedule,
            CarbonImmutable::parse('2026-12-16 08:00', 'Asia/Jakarta'),
            1,
        );

        $this->assertCount(1, $occurrences);
        $this->assertSame('2026-12-16 20:30', $occurrences[0]->activityAt->format('Y-m-d H:i'));
        $this->assertSame('2026-12-16 14:30', $occurrences[0]->deliverAt->format('Y-m-d H:i'));
    }

    public function test_effective_values_prefer_exception(): void
    {
        $schedule = $this->schedule([], [
            $this->exception([
                'scheduled_notification_id' => 'schedule-1',
                'activity_date' => '2026-12-23',
                'training_time' => '20:30:00',
                'end_time' => '22:00:00',
                'location' => 'GOR Gondrong',
            ]),
        ]);

        $effective = $this->calculator()->effectiveFor(
            $schedule,
            CarbonImmutable::parse('2026-12-23', 'Asia/Jakarta'),
        );

        $this->assertSame('20:30', $effective['time']);
        $this->assertSame('22:00', $effective['end_time']);
        $this->assertSame('GOR Gondrong', $effective['location']);

        $normal = $this->calculator()->effectiveFor(
            $schedule,
            CarbonImmutable::parse('2026-12-30', 'Asia/Jakarta'),
        );

        $this->assertSame('19:30', $normal['time']);
        $this->assertSame('21:30', $normal['end_time']);
        $this->assertSame('Masjid Al Firdaus', $normal['location']);
    }

    public function test_end_time_follows_schedule_and_exception(): void
    {
        $schedule = $this->schedule(['end_time' => '21:30:00'], [
            $this->exception([
                'scheduled_notification_id' => 'schedule-1',
                'activity_date' => '2026-12-23',
                'training_time' => '20:30:00',
                'end_time' => '22:00:00',
            ]),
        ]);

        $dates = array_map(
            fn (array $row) => $row['date']->format('Y-m-d').' '.$row['time'].'-'.$row['end_time'],
            $this->calculator()->trainingDates(
                $schedule,
                CarbonImmutable::parse('2026-12-01 08:00', 'Asia/Jakarta'),
                45,
            ),
        );

        $this->assertSame([
            '2026-12-16 19:30-21:30',
            '2026-12-23 20:30-22:00',
            '2026-12-30 19:30-21:30',
        ], $dates);
    }
}
