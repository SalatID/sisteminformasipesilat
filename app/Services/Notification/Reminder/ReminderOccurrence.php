<?php

namespace App\Services\Notification\Reminder;

use Carbon\CarbonImmutable;

/**
 * Satu kemunculan = satu pengingat untuk satu tanggal latihan.
 *
 * `activityAt` = waktu latihan (dipakai isi pesan), `deliverAt` = waktu kirim
 * (= `activityAt` − offset pengingat).
 */
final class ReminderOccurrence
{
    public function __construct(
        public readonly CarbonImmutable $activityAt,
        public readonly CarbonImmutable $deliverAt,
        public readonly int $offsetMinutes,
        public readonly string $reminderId,
        public readonly bool $isExtra = false,
    ) {}

    public function activityDate(): string
    {
        return $this->activityAt->format('Y-m-d');
    }
}
