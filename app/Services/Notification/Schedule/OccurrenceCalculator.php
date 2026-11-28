<?php

namespace App\Services\Notification\Schedule;

use App\Models\ScheduledNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Menghitung daftar kemunculan jadwal. Semua perhitungan memakai zona waktu
 * `notifications.schedules.timezone` (default Asia/Jakarta) dan tanggal
 * kalender nyata, sehingga tanggal mustahil (31 Februari) otomatis dilewati.
 *
 * Sebuah kemunculan menyimpan dua tanggal:
 *   - `activityAt`  : tanggal & jam kegiatan (mis. latihan Senin 22 Nov),
 *   - `deliverAt`   : waktu kirim = `activityAt` dikurangi `advance_days`
 *                     (mis. H-1 → dikirim Minggu 21 Nov pukul jam kirim).
 * Runner & planner memakai `deliverAt`; template pesan memakai `activityAt`.
 */
class OccurrenceCalculator
{
    private string $timezone;

    public function __construct(?string $timezone = null)
    {
        $this->timezone = $timezone
            ?: (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));
    }

    /**
     * Kemunculan untuk sebuah jadwal dalam horizon planner, berupa waktu kirim.
     *
     * @return array<int, CarbonImmutable>
     */
    public function forSchedule(ScheduledNotification $schedule, ?CarbonImmutable $now = null): array
    {
        return array_map(
            fn (Occurrence $occurrence) => $occurrence->deliverAt,
            $this->occurrencesFor($schedule, $now),
        );
    }

    /**
     * Kemunculan (tanggal kegiatan + waktu kirim) untuk sebuah jadwal dalam
     * horizon planner, sudah difilter: hanya waktu kirim yang belum lewat.
     *
     * @return array<int, Occurrence>
     */
    public function occurrencesFor(ScheduledNotification $schedule, ?CarbonImmutable $now = null, ?int $horizonDays = null): array
    {
        $now = ($now ?? CarbonImmutable::now($this->timezone))->setTimezone($this->timezone);
        $horizon = max(1, $horizonDays ?? (int) config('notifications.schedules.horizon_days', 60));

        $advanceDays = max(0, (int) ($schedule->advance_days ?? 0));

        // Kegiatan paling awal yang perlu dihitung: yang waktu kirimnya masih
        // hari ini atau lebih. Rentang tetap dimulai hari ini (bukan
        // `hari ini + advance`) supaya kegiatan besok pada jadwal H-1 tidak
        // hilang saat planner dijalankan siang hari; ambang bawah dipakai
        // terpisah di bawah.
        $occurrences = $this->build(
            $this->attributes($schedule),
            $now->startOfDay(),
            $now->addDays($horizon)->startOfDay(),
            $advanceDays,
            $now, // ambang bawah waktu kirim
        );

        // Jangan membuat run untuk jam yang sudah lewat hari ini. Run yang
        // sudah terkirim tetap ada di DB dan tidak tersentuh planner.
        return array_values(array_filter(
            $occurrences,
            fn (Occurrence $occurrence) => $occurrence->deliverAt->greaterThanOrEqualTo($now),
        ));
    }

    /**
     * Kemunculan mentah (tanpa filter jam) di antara dua tanggal, memakai
     * waktu kirim = tanggal kegiatan − `advance_days`.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<int, CarbonImmutable>
     */
    public function datesBetween(array $attributes, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_map(
            fn (Occurrence $occurrence) => $occurrence->deliverAt,
            $this->build($attributes, $from, $to),
        );
    }

    /**
     * Semua kemunculan di antara dua tanggal (inklusif), tanpa memfilter jam.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<int, Occurrence>
     */
    public function build(
        array $attributes,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $advanceDays = null,
        ?CarbonImmutable $notBefore = null,
    ): array {
        // `$from`/`$to` = rentang TANGGAL KEGIATAN yang dijadwalkan.
        $rangeStart = $from->setTimezone($this->timezone)->startOfDay();
        $rangeEnd = $to->setTimezone($this->timezone)->startOfDay();

        $advanceDays = $advanceDays === null
            ? max(0, (int) ($attributes['advance_days'] ?? 0))
            : max(0, $advanceDays);

        $startDate = ! empty($attributes['start_date'])
            ? CarbonImmutable::parse((string) $attributes['start_date'], $this->timezone)->startOfDay()
            : $rangeStart;

        $endDate = ! empty($attributes['end_date'])
            ? CarbonImmutable::parse((string) $attributes['end_date'], $this->timezone)->startOfDay()
            : $rangeEnd;

        // Dengan jarak kirim, kegiatan paling awal yang waktu kirimnya sudah
        // masuk rentang adalah `rangeStart + advance`. Tanpa jarak kirim,
        // rentang tanggal = tanggal kegiatan = waktu kirim.
        $scanStart = $rangeStart->addDays($advanceDays);

        $cursor = $scanStart->greaterThan($startDate) ? $scanStart : $startDate;
        $last = $rangeEnd->lessThan($endDate) ? $rangeEnd : $endDate;

        if ($cursor->greaterThan($last)) {
            return [];
        }

        [$hour, $minute] = $this->timeParts((string) ($attributes['time'] ?? '00:00'));
        $frequency = (string) ($attributes['frequency'] ?? 'once');

        // Ambang bawah waktu kirim (dipakai planner: jam yang sudah lewat hari
        // ini tidak dijadwalkan). Kegiatan tetap boleh bertanggal hari ini.
        $allowed = fn (Occurrence $occurrence) => $notBefore === null
            || $occurrence->deliverAt->greaterThanOrEqualTo($notBefore);

        if ($frequency === 'once') {
            if ($startDate->lessThan($scanStart) || $startDate->greaterThan($last)) {
                return [];
            }

            $occurrence = new Occurrence(
                $startDate->setTime($hour, $minute),
                $startDate->subDays($advanceDays)->setTime($hour, $minute),
            );

            return $allowed($occurrence) ? [$occurrence] : [];
        }

        $daysOfWeek = $this->intList($attributes['days_of_week'] ?? []);
        $datesOfMonth = $this->intList($attributes['dates_of_month'] ?? []);
        $weeksOfMonth = $this->intList($attributes['weeks_of_month'] ?? []);
        $monthlyMode = (string) ($attributes['monthly_mode'] ?? 'date');

        $occurrences = [];

        for ($date = $cursor; $date->lessThanOrEqualTo($last); $date = $date->addDay()) {
            $matches = match ($frequency) {
                'daily' => true,
                'weekly' => in_array($date->dayOfWeekIso, $daysOfWeek, true),
                'monthly' => $monthlyMode === 'week'
                    ? $this->matchesWeekOfMonth($date, $daysOfWeek, $weeksOfMonth)
                    : in_array($date->day, $datesOfMonth, true),
                default => false,
            };

            if (! $matches) {
                continue;
            }

            $occurrence = new Occurrence(
                $date->setTime($hour, $minute),
                $date->subDays($advanceDays)->setTime($hour, $minute),
            );

            if ($allowed($occurrence)) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * @param  array<int, int>  $daysOfWeek
     * @param  array<int, int>  $weeksOfMonth
     */
    private function matchesWeekOfMonth(CarbonImmutable $date, array $daysOfWeek, array $weeksOfMonth): bool
    {
        if (! in_array($date->dayOfWeekIso, $daysOfWeek, true)) {
            return false;
        }

        $weekIndex = intdiv($date->day - 1, 7) + 1;
        $isLastOccurrence = $date->day + 7 > $date->daysInMonth;

        if (in_array($weekIndex, $weeksOfMonth, true)) {
            return true;
        }

        // Nilai 5 = kemunculan terakhir hari tersebut pada bulan itu.
        return in_array(5, $weeksOfMonth, true) && $isLastOccurrence;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function timeParts(string $time): array
    {
        $parts = explode(':', $time);
        $hour = (int) ($parts[0] ?? 0);
        $minute = (int) ($parts[1] ?? 0);

        return [max(0, min(23, $hour)), max(0, min(59, $minute))];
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

    /**
     * @return array<string, mixed>
     */
    private function attributes(ScheduledNotification $schedule): array
    {
        return [
            'frequency' => $schedule->frequency,
            'time' => $schedule->timeLabel(),
            'days_of_week' => $schedule->days_of_week,
            'monthly_mode' => $schedule->monthly_mode,
            'dates_of_month' => $schedule->dates_of_month,
            'weeks_of_month' => $schedule->weeks_of_month,
            'start_date' => $schedule->start_date?->toDateString(),
            'end_date' => $schedule->end_date?->toDateString(),
            'advance_days' => (int) ($schedule->advance_days ?? 0),
        ];
    }

    public static function dayName(CarbonInterface $date): string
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

    public static function monthName(CarbonInterface $date): string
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

    public static function dateLabel(CarbonInterface $date): string
    {
        return $date->day.' '.self::monthName($date).' '.$date->year;
    }
}
