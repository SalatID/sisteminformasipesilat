<?php

namespace App\Services\Notification\Schedule;

use App\Models\ScheduledNotification;
use App\Services\Notification\Reminder\ReminderCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Merender template pesan pengingat & pengumuman.
 *
 * Variabel: {nama_jadwal}, {hari}, {tanggal}, {jam}, {tempat}, {alasan}.
 * Variabel lain ditolak saat validasi form agar tidak muncul sebagai teks
 * mentah di WhatsApp.
 */
class MessageTemplate
{
    public const VARIABLES = ['nama_jadwal', 'tanggal', 'tanggal_angka', 'hari', 'jam', 'jam_selesai', 'tempat', 'alasan'];

    /**
     * @return array<int, string>
     */
    public function unknownVariables(?string $template): array
    {
        if ($template === null || trim($template) === '') {
            return [];
        }

        preg_match_all('/\{\s*([a-zA-Z0-9_]+)\s*\}/u', $template, $matches);

        $found = array_values(array_unique(array_map(
            fn (string $value) => mb_strtolower($value, 'UTF-8'),
            $matches[1] ?? [],
        )));

        return array_values(array_diff($found, self::VARIABLES));
    }

    /**
     * @param  array<string, string>  $values
     */
    public function render(string $template, array $values): string
    {
        $replacements = [];

        foreach (self::VARIABLES as $variable) {
            $replacements['{'.$variable.'}'] = (string) ($values[$variable] ?? '');
        }

        return strtr($template, $replacements);
    }

    /**
     * Nilai variabel untuk satu kemunculan.
     *
     * @return array<string, string>
     */
    public function values(
        ScheduledNotification $schedule,
        CarbonInterface $occurrence,
        ?string $reason = null,
        ?string $location = null,
        ?string $endTime = null,
    ): array {
        $end = $endTime !== null ? $endTime : (string) ($schedule->end_time ?? '');

        return [
            'nama_jadwal' => (string) $schedule->name,
            'tanggal' => ReminderCalculator::dayDateLabel($occurrence),
            'tanggal_angka' => ReminderCalculator::dateLabel($occurrence),
            'hari' => ReminderCalculator::dayName($occurrence),
            'jam' => $occurrence->format('H:i'),
            'jam_selesai' => $end === '' ? '' : substr($end, 0, 5),
            'tempat' => (string) ($location ?: ($schedule->location ?? '')),
            'alasan' => (string) ($reason ?? ''),
        ];
    }

    /**
     * Nilai contoh untuk pratinjau di form.
     *
     * @return array<string, string>
     */
    public function sampleValues(
        ScheduledNotification $schedule,
        ?CarbonInterface $date = null,
        ?ReminderCalculator $calculator = null,
    ): array {
        $calculator ??= new ReminderCalculator;
        $activityAt = $date ?? $this->sampleActivityAt($schedule, $calculator);
        $effective = $calculator->effectiveFor(
            $schedule,
            \Carbon\CarbonImmutable::instance($activityAt)->startOfDay(),
        );

        return $this->values(
            $schedule,
            $activityAt,
            'hujan deras',
            $effective['location'],
            $effective['end_time'],
        );
    }

    /**
     * Tanggal latihan pertama yang akan datang (untuk pratinjau).
     */
    public function sampleActivityAt(
        ScheduledNotification $schedule,
        ?ReminderCalculator $calculator = null,
    ): CarbonInterface {
        $calculator ??= new ReminderCalculator;
        $timezone = (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));
        $now = CarbonImmutable::now($timezone);
        $horizon = (int) config('notifications.schedules.horizon_days', 60) + 30;

        $occurrences = $calculator->occurrences($schedule, $now, $horizon);

        if ($occurrences !== []) {
            return $occurrences[0]->activityAt;
        }

        $fallback = $schedule->start_date
            ? CarbonImmutable::parse($schedule->start_date->toDateString(), $timezone)
            : $now;

        return $fallback->setTimeFromTimeString($schedule->timeLabel().':00');
    }

    public function holidayMessage(?ScheduledNotification $schedule = null): string
    {
        $custom = trim((string) ($schedule?->holiday_message ?? ''));

        return $custom !== '' ? $custom : (string) config('notifications.schedules.default_holiday_message');
    }

    public function changeMessage(?ScheduledNotification $schedule = null): string
    {
        $custom = trim((string) ($schedule?->change_message ?? ''));

        return $custom !== '' ? $custom : (string) config('notifications.schedules.default_change_message');
    }

    /**
     * Template pesan pengingat: kolom `message`; bila kosong jatuh ke template
     * bawaan sehingga pratinjau & kirim tes tetap berisi teks bermakna.
     */
    public function trainingMessage(ScheduledNotification $schedule): string
    {
        $template = trim((string) $schedule->message);

        if ($template === '') {
            $template = (string) config('notifications.schedules.default_training_message');
        }

        return $template;
    }
}
