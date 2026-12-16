<?php

namespace App\Services\Notification\Schedule;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationException;
use App\Models\ScheduledNotificationRun;
use App\Services\Notification\Reminder\AnnouncementSender;
use App\Services\Notification\Reminder\ReminderCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pembatalan satu TANGGAL latihan (semua pengingat tanggal itu).
 *
 * Dipakai webhook `/cancel-schedule` dan tombol "Batalkan" di halaman detail.
 * Identitas: kode jadwal + tanggal, atau `provider_message_id` pesan yang dibalas.
 */
class CancelScheduleService
{
    public function __construct(
        private readonly ReminderCalculator $calculator,
        private readonly AnnouncementSender $announcer,
    ) {}

    public function resolve(?string $code, ?string $replyToId): CancelResolution
    {
        $byCode = null;

        if ($code !== null && trim($code) !== '') {
            $byCode = $this->resolveCode($code);

            if ($byCode instanceof CancelResolution && $byCode->status === 'not_found') {
                $byCode = null;
            }
        }

        $byReply = null;

        if ($replyToId !== null && trim($replyToId) !== '') {
            $byReply = $this->resolveReply($replyToId);
        }

        if ($byCode instanceof CancelResolution && $byReply instanceof CancelResolution) {
            $sameSchedule = $byCode->schedule?->id === $byReply->schedule?->id;
            $sameDate = $byCode->date?->toDateString() === $byReply->date?->toDateString();

            return $sameSchedule && $sameDate ? $byCode : CancelResolution::mismatch();
        }

        if ($byCode instanceof CancelResolution) {
            return $byCode;
        }

        if ($byReply instanceof CancelResolution) {
            return $byReply;
        }

        if ($code !== null && trim($code) !== '') {
            return CancelResolution::notFound();
        }

        return CancelResolution::missingQuote();
    }

    /**
     * Validasi tambahan setelah target ditemukan.
     */
    public function validate(CancelResolution $resolution): CancelResolution
    {
        if (! $resolution->isOk()) {
            return $resolution;
        }

        $schedule = $resolution->schedule;
        $date = $resolution->date;

        if (! $schedule || $schedule->trashed() || ! $schedule->is_active) {
            return CancelResolution::inactive($schedule, $date);
        }

        if ($date->lessThan($this->todayStart())) {
            return CancelResolution::past($schedule, $date);
        }

        if ($this->exceptionOn($schedule, $date)?->isCancelled()) {
            return CancelResolution::already($schedule, $date);
        }

        if (! $this->isTrainingDate($schedule, $date)) {
            return CancelResolution::notFound();
        }

        return $resolution;
    }

    public function cancel(
        ScheduledNotification $schedule,
        CarbonImmutable $date,
        string $reason,
        string $source = 'webhook',
        ?string $actor = null,
        bool $announce = true,
    ): CancelOutcome {
        $exception = DB::transaction(function () use ($schedule, $date, $reason, $source, $actor) {
            $exception = ScheduledNotificationException::firstOrNew([
                'scheduled_notification_id' => $schedule->id,
                'activity_date' => $date->toDateString(),
            ]);

            $exception->forceFill([
                'cancelled_at' => $exception->cancelled_at ?? now(),
                'cancel_source' => $source,
                'cancelled_by' => $actor,
                'note' => mb_substr($reason, 0, 255),
            ])->save();

            $schedule->runs()
                ->whereNotNull('reminder_id')
                ->whereDate('activity_at', $date->toDateString())
                ->where('status', ScheduledNotificationRun::STATUS_PENDING)
                ->update([
                    'status' => ScheduledNotificationRun::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancel_reason' => mb_substr($reason, 0, 255),
                    'updated_at' => now(),
                ]);

            return $exception;
        });

        $announcementSent = false;

        if ($announce && $exception->announced_at === null) {
            $announcementSent = $this->announcer->announceHoliday($exception)->success;
        }

        Log::channel('cron')->info('Latihan dibatalkan', [
            'schedule' => $schedule->code,
            'date' => $date->toDateString(),
            'source' => $source,
            'actor' => $actor,
            'reason' => $reason,
            'announcement_sent' => $announcementSent,
        ]);

        return CancelOutcome::cancelled($schedule, $date, $announcementSent);
    }

    /**
     * Batalkan lewat UI (tanpa parser).
     */
    public function cancelDate(
        ScheduledNotification $schedule,
        CarbonImmutable $date,
        string $reason,
        ?string $actor = null,
        bool $announce = true,
    ): CancelOutcome {
        $resolution = $this->validate(CancelResolution::ok($schedule, $date));

        if (! $resolution->isOk()) {
            return CancelOutcome::fromResolution($resolution);
        }

        return $this->cancel($schedule, $date, $reason, 'web', $actor, $announce);
    }

    private function resolveCode(string $code): CancelResolution
    {
        $code = mb_strtoupper(trim($code), 'UTF-8');

        if (preg_match('/^([A-Z0-9]+)-(\d{8})$/', $code, $matches) === 1) {
            $schedule = $this->findSchedule($matches[1]);

            if (! $schedule) {
                return CancelResolution::notFound();
            }

            $date = CarbonImmutable::createFromFormat('Ymd', $matches[2], $this->timezone());

            if (! $date) {
                return CancelResolution::notFound();
            }

            return CancelResolution::ok($schedule, $date->startOfDay());
        }

        $schedule = $this->findSchedule($code);

        if (! $schedule) {
            return CancelResolution::notFound();
        }

        $limit = max(1, (int) config('notifications.cancel_schedule.schedule_only_preview', 3));

        return CancelResolution::scheduleOnly($schedule, $this->calculator->nextDates($schedule, $limit));
    }

    private function resolveReply(string $replyToId): ?CancelResolution
    {
        $run = $this->findRunByReply($replyToId);

        if (! $run || ! $run->activity_at) {
            return null;
        }

        $schedule = ScheduledNotification::withTrashed()->find($run->scheduled_notification_id);

        if (! $schedule) {
            return null;
        }

        return CancelResolution::ok(
            $schedule,
            CarbonImmutable::parse($run->activity_at->toDateString(), $this->timezone())->startOfDay(),
        );
    }

    private function findRunByReply(string $replyToId): ?ScheduledNotificationRun
    {
        $replyToId = trim($replyToId);

        if ($replyToId === '') {
            return null;
        }

        $run = ScheduledNotificationRun::query()
            ->whereNotNull('reminder_id')
            ->where('provider_message_id', $replyToId)
            ->first();

        if ($run) {
            return $run;
        }

        // WAHA kadang melaporkan id dengan prefix true_/false_ berbeda.
        $suffix = preg_replace('/^(true|false)_/i', '', $replyToId);

        if ($suffix === '' || $suffix === $replyToId || strlen($suffix) < 16) {
            return null;
        }

        return ScheduledNotificationRun::query()
            ->whereNotNull('reminder_id')
            ->where(function ($query) use ($suffix) {
                $query->where('provider_message_id', $suffix)
                    ->orWhere('provider_message_id', 'true_'.$suffix)
                    ->orWhere('provider_message_id', 'false_'.$suffix);
            })
            ->first();
    }

    private function findSchedule(string $code): ?ScheduledNotification
    {
        return ScheduledNotification::query()
            ->whereRaw('UPPER(code) = ?', [mb_strtoupper($code, 'UTF-8')])
            ->first();
    }

    private function isTrainingDate(ScheduledNotification $schedule, CarbonImmutable $date): bool
    {
        foreach ($this->calculator->trainingDates($schedule) as $row) {
            if ($row['date']->toDateString() === $date->toDateString()) {
                return true;
            }
        }

        return false;
    }

    private function exceptionOn(ScheduledNotification $schedule, CarbonImmutable $date): ?ScheduledNotificationException
    {
        return ScheduledNotificationException::query()
            ->where('scheduled_notification_id', $schedule->id)
            ->where('activity_date', $date->toDateString())
            ->first();
    }

    private function todayStart(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    private function timezone(): string
    {
        return (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));
    }
}
