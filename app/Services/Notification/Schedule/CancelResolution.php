<?php

namespace App\Services\Notification\Schedule;

use App\Models\ScheduledNotification;
use Carbon\CarbonImmutable;

/**
 * Hasil resolusi kode/reply menjadi satu TANGGAL latihan (bukan satu run).
 */
class CancelResolution
{
    /**
     * @param  array<int, array{date: CarbonImmutable, time: string, is_extra: bool}>  $dates
     */
    public function __construct(
        public readonly string $status,
        public readonly ?ScheduledNotification $schedule = null,
        public readonly ?CarbonImmutable $date = null,
        public readonly array $dates = [],
        public readonly ?string $detail = null,
    ) {}

    public static function ok(ScheduledNotification $schedule, CarbonImmutable $date): self
    {
        return new self('ok', $schedule, $date);
    }

    public static function notFound(): self
    {
        return new self('not_found');
    }

    public static function missingQuote(): self
    {
        return new self('missing_quote');
    }

    /**
     * @param  array<int, array{date: CarbonImmutable, time: string, is_extra: bool}>  $dates
     */
    public static function scheduleOnly(ScheduledNotification $schedule, array $dates): self
    {
        return new self('schedule_only', $schedule, null, $dates);
    }

    public static function mismatch(): self
    {
        return new self('mismatch');
    }

    public static function already(ScheduledNotification $schedule, CarbonImmutable $date): self
    {
        return new self('already', $schedule, $date);
    }

    public static function past(ScheduledNotification $schedule, CarbonImmutable $date): self
    {
        return new self('past', $schedule, $date);
    }

    public static function inactive(ScheduledNotification $schedule, CarbonImmutable $date): self
    {
        return new self('inactive', $schedule, $date);
    }

    public function isOk(): bool
    {
        return $this->status === 'ok';
    }
}
