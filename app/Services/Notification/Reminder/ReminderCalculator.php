<?php

namespace App\Services\Notification\Reminder;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationException;
use App\Models\ScheduledNotificationReminder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Menghitung tanggal latihan dan waktu kirim pengingat.
 *
 * Aturan:
 *  - tanggal latihan = setiap tanggal pada [start_date, end_date] yang
 *    hari-nya ada di `days_of_week`;
 *  - rentang satu hari (start == end) = sekali jalan, filter hari diabaikan;
 *  - `scheduled_notification_exceptions` menimpa jam/tempat satu tanggal,
 *    menandai libur (`cancelled_at`), atau menambah tanggal di luar pola
 *    (`is_extra`);
 *  - waktu kirim = waktu latihan − `offset_minutes` pengingat.
 */
class ReminderCalculator
{
    private string $timezone;

    public function __construct(?string $timezone = null)
    {
        $this->timezone = $timezone
            ?: (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));
    }

    /**
     * Tanggal latihan dalam horizon planner.
     *
     * @return array<int, array{date: CarbonImmutable, time: string, is_extra: bool}>
     */
    public function trainingDates(
        ScheduledNotification $schedule,
        ?CarbonImmutable $now = null,
        ?int $horizonDays = null,
    ): array {
        $now = ($now ?? CarbonImmutable::now($this->timezone))->setTimezone($this->timezone);
        $horizon = max(1, $horizonDays ?? (int) config('notifications.schedules.horizon_days', 60));

        $windowStart = $now->startOfDay();
        $windowEnd = $now->addDays($horizon)->startOfDay();

        $start = $schedule->start_date
            ? CarbonImmutable::parse($schedule->start_date->toDateString(), $this->timezone)->startOfDay()
            : $windowStart;

        $end = $schedule->end_date
            ? CarbonImmutable::parse($schedule->end_date->toDateString(), $this->timezone)->startOfDay()
            : $windowEnd;

        $cursor = $start->greaterThan($windowStart) ? $start : $windowStart;
        $last = $end->lessThan($windowEnd) ? $end : $windowEnd;

        $exceptions = $this->exceptions($schedule);

        // Rentang satu hari = latihan sekali jalan; filter hari diabaikan.
        $singleDay = $schedule->start_date !== null
            && $schedule->end_date !== null
            && $start->equalTo($end);

        $days = $this->intList($schedule->days_of_week);
        $defaultTime = $this->timeLabel((string) $schedule->time);
        $defaultEnd = $schedule->end_time ? $this->timeLabel((string) $schedule->end_time) : '';

        $dates = [];

        if ($cursor->lessThanOrEqualTo($last)) {
            for ($date = $cursor; $date->lessThanOrEqualTo($last); $date = $date->addDay()) {
                $key = $date->format('Y-m-d');
                $exception = $exceptions->get($key);

                if ($exception?->isCancelled()) {
                    continue;
                }

                if (! $singleDay && ! in_array($date->dayOfWeekIso, $days, true)) {
                    continue;
                }

                $dates[$key] = [
                    'date' => $date,
                    'time' => $exception?->training_time
                        ? $this->timeLabel((string) $exception->training_time)
                        : $defaultTime,
                    'end_time' => $exception?->end_time
                        ? $this->timeLabel((string) $exception->end_time)
                        : $defaultEnd,
                    'is_extra' => false,
                ];
            }
        }

        // Tanggal tambahan di luar pola (mis. pindah dari Rabu ke Kamis).
        foreach ($exceptions as $key => $exception) {
            if (! $exception->is_extra || $exception->isCancelled() || isset($dates[$key])) {
                continue;
            }

            $date = CarbonImmutable::parse($key, $this->timezone)->startOfDay();

            if ($date->lessThan($windowStart) || $date->greaterThan($windowEnd)) {
                continue;
            }

            $dates[$key] = [
                'date' => $date,
                'time' => $exception->training_time
                    ? $this->timeLabel((string) $exception->training_time)
                    : $defaultTime,
                'end_time' => $exception->end_time
                    ? $this->timeLabel((string) $exception->end_time)
                    : $defaultEnd,
                'is_extra' => true,
            ];
        }

        ksort($dates);

        return array_values($dates);
    }

    /**
     * Semua kemunculan (tanggal × pengingat) yang waktu kirimnya belum lewat.
     *
     * @return array<int, ReminderOccurrence>
     */
    public function occurrences(
        ScheduledNotification $schedule,
        ?CarbonImmutable $now = null,
        ?int $horizonDays = null,
    ): array {
        $now = ($now ?? CarbonImmutable::now($this->timezone))->setTimezone($this->timezone);
        $reminders = $this->reminders($schedule);

        if ($reminders->isEmpty()) {
            return [];
        }

        $occurrences = [];

        foreach ($this->trainingDates($schedule, $now, $horizonDays) as $row) {
            [$hour, $minute] = $this->timeParts($row['time']);
            $activityAt = $row['date']->setTime($hour, $minute);

            foreach ($reminders as $reminder) {
                $offset = max(0, (int) $reminder->offset_minutes);
                $deliverAt = $activityAt->subMinutes($offset);

                if ($deliverAt->lessThan($now)) {
                    continue;
                }

                $occurrences[] = new ReminderOccurrence(
                    $activityAt,
                    $deliverAt,
                    $offset,
                    (string) $reminder->getKey(),
                    $row['is_extra'],
                );
            }
        }

        usort(
            $occurrences,
            fn (ReminderOccurrence $a, ReminderOccurrence $b) => $a->deliverAt <=> $b->deliverAt,
        );

        return $occurrences;
    }

    /**
     * Tanggal latihan terdekat (untuk pratinjau / perintah batal tanpa tanggal).
     *
     * @return array<int, array{date: CarbonImmutable, time: string, is_extra: bool}>
     */
    public function nextDates(
        ScheduledNotification $schedule,
        int $limit = 3,
        ?CarbonImmutable $now = null,
    ): array {
        return array_slice($this->trainingDates($schedule, $now), 0, max(1, $limit));
    }

    /**
     * Jam, jam selesai, & tempat efektif untuk satu tanggal (memperhitungkan
     * pengecualian).
     *
     * @return array{time: string, end_time: string, location: string}
     */
    public function effectiveFor(ScheduledNotification $schedule, CarbonImmutable $date): array
    {
        $exception = $this->exceptions($schedule)->get($date->format('Y-m-d'));

        return [
            'time' => $exception?->training_time
                ? $this->timeLabel((string) $exception->training_time)
                : $this->timeLabel((string) $schedule->time),
            'end_time' => $exception?->end_time
                ? $this->timeLabel((string) $exception->end_time)
                : ($schedule->end_time ? $this->timeLabel((string) $schedule->end_time) : ''),
            'location' => (string) ($exception?->location ?: $schedule->location ?: ''),
        ];
    }

    /**
     * @return Collection<string, ScheduledNotificationException>
     */
    private function exceptions(ScheduledNotification $schedule): Collection
    {
        if (! $schedule->exists && ! $schedule->relationLoaded('exceptions')) {
            return collect();
        }

        $rows = $schedule->relationLoaded('exceptions')
            ? $schedule->exceptions
            : $schedule->exceptions()->get();

        return $rows->keyBy(fn (ScheduledNotificationException $exception) => $exception->activity_date->format('Y-m-d'));
    }

    /**
     * @return Collection<int, ScheduledNotificationReminder>
     */
    private function reminders(ScheduledNotification $schedule): Collection
    {
        if (! $schedule->exists && ! $schedule->relationLoaded('reminders')) {
            return collect();
        }

        $rows = $schedule->relationLoaded('reminders')
            ? $schedule->reminders
            : $schedule->reminders()->get();

        return $rows->sortBy('offset_minutes')->values();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function timeParts(string $time): array
    {
        $parts = explode(':', $time);

        return [
            max(0, min(23, (int) ($parts[0] ?? 0))),
            max(0, min(59, (int) ($parts[1] ?? 0))),
        ];
    }

    private function timeLabel(string $time): string
    {
        return substr($time, 0, 5);
    }

    /**
     * @return array<int, int>
     */
    private function intList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $value)));
    }

    public static function dayName(\Carbon\CarbonInterface $date): string
    {
        return [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ][$date->dayOfWeekIso] ?? '';
    }

    public static function monthName(\Carbon\CarbonInterface $date): string
    {
        return [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ][$date->month] ?? '';
    }

    public static function dateLabel(\Carbon\CarbonInterface $date): string
    {
        return $date->day.' '.self::monthName($date).' '.$date->year;
    }

    /**
     * Hari + tanggal, dipakai variabel `{tanggal}`: "Kamis, 17 Desember 2026".
     */
    public static function dayDateLabel(\Carbon\CarbonInterface $date): string
    {
        return self::dayName($date).', '.self::dateLabel($date);
    }
}
