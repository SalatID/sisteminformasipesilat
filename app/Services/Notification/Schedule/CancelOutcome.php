<?php

namespace App\Services\Notification\Schedule;

use App\Models\ScheduledNotification;
use Carbon\CarbonImmutable;

/**
 * Hasil eksekusi pembatalan satu tanggal latihan.
 */
class CancelOutcome
{
    public function __construct(
        public readonly string $status,
        public readonly ?ScheduledNotification $schedule = null,
        public readonly ?CarbonImmutable $date = null,
        public readonly bool $announcementSent = false,
        public readonly ?string $error = null,
    ) {}

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public static function cancelled(
        ScheduledNotification $schedule,
        CarbonImmutable $date,
        bool $announcementSent,
    ): self {
        return new self('cancelled', $schedule, $date, $announcementSent);
    }

    public static function fromResolution(CancelResolution $resolution): self
    {
        return new self($resolution->status, $resolution->schedule, $resolution->date);
    }

    public static function error(?string $error = null): self
    {
        return new self('error', null, null, false, $error);
    }
}
