<?php

namespace App\Services\Notification\Reminder;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationRun;
use Carbon\CarbonImmutable;

/**
 * Membuat/menyegarkan baris run: satu run = satu pengingat × satu tanggal
 * latihan. Kunci idempotensinya `(reminder_id, activity_at)`, sehingga
 * mengubah jam latihan hanya memperbarui `occurrence_at` baris yang sama.
 */
class ReminderPlanner
{
    public function __construct(
        private readonly ReminderCalculator $calculator,
    ) {}

    /**
     * @return int jumlah run baru
     */
    public function plan(ScheduledNotification $schedule, ?CarbonImmutable $now = null, bool $purgeStale = true): int
    {
        if (! $schedule->is_active || $schedule->trashed()) {
            return 0;
        }

        $occurrences = $this->calculator->occurrences($schedule, $now);
        $keep = [];
        $created = 0;

        foreach ($occurrences as $occurrence) {
            $activityAt = $occurrence->activityAt->format('Y-m-d H:i:s');
            $deliverAt = $occurrence->deliverAt->format('Y-m-d H:i:s');
            $keep[$occurrence->reminderId.'|'.$activityAt] = true;

            $run = ScheduledNotificationRun::firstOrCreate(
                [
                    'reminder_id' => $occurrence->reminderId,
                    'activity_at' => $activityAt,
                ],
                [
                    'scheduled_notification_id' => $schedule->id,
                    'occurrence_at' => $deliverAt,
                    'offset_minutes' => $occurrence->offsetMinutes,
                    'status' => ScheduledNotificationRun::STATUS_PENDING,
                ],
            );

            if ($run->wasRecentlyCreated) {
                $created++;

                continue;
            }

            if ($run->isPending() && $run->occurrence_at->format('Y-m-d H:i:s') !== $deliverAt) {
                $run->update(['occurrence_at' => $deliverAt]);
            }
        }

        if ($purgeStale) {
            $this->purgeStalePending($schedule, $keep);
        }

        return $created;
    }

    /**
     * Setelah jadwal diubah: pending dibuang lalu dibuat ulang sesuai pola
     * terbaru. Run final (sent/failed/cancelled/missed) tidak disentuh.
     *
     * @return array{deleted: int, created: int}
     */
    public function refresh(ScheduledNotification $schedule, ?CarbonImmutable $now = null): array
    {
        $deleted = $schedule->runs()
            ->where('status', ScheduledNotificationRun::STATUS_PENDING)
            ->whereNotNull('reminder_id')
            ->delete();

        $created = $this->plan($schedule, $now, false);

        return ['deleted' => $deleted, 'created' => $created];
    }

    /**
     * Batalkan pending saat jadwal dinonaktifkan/dihapus.
     */
    public function cancelPending(ScheduledNotification $schedule, string $reason = 'jadwal dinonaktifkan'): int
    {
        return $schedule->runs()
            ->where('status', ScheduledNotificationRun::STATUS_PENDING)
            ->update([
                'status' => ScheduledNotificationRun::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => mb_substr($reason, 0, 255),
                'updated_at' => now(),
            ]);
    }

    /**
     * Jaring pengaman: pending milik jadwal nonaktif/terhapus.
     */
    public function cancelOrphanRuns(): int
    {
        return ScheduledNotificationRun::query()
            ->where('status', ScheduledNotificationRun::STATUS_PENDING)
            ->where(function ($query) {
                $query->whereHas('schedule', fn ($schedule) => $schedule->where('is_active', false))
                    ->orWhereDoesntHave('schedule');
            })
            ->update([
                'status' => ScheduledNotificationRun::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => 'jadwal dinonaktifkan',
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, bool>  $keep
     */
    private function purgeStalePending(ScheduledNotification $schedule, array $keep): void
    {
        $pending = $schedule->runs()
            ->where('status', ScheduledNotificationRun::STATUS_PENDING)
            ->whereNotNull('reminder_id')
            ->get(['id', 'reminder_id', 'activity_at']);

        $staleIds = $pending
            ->filter(function (ScheduledNotificationRun $run) use ($keep) {
                $key = $run->reminder_id.'|'.$run->activity_at->format('Y-m-d H:i:s');

                return ! isset($keep[$key]);
            })
            ->pluck('id')
            ->all();

        if ($staleIds !== []) {
            ScheduledNotificationRun::query()->whereKey($staleIds)->delete();
        }
    }
}
