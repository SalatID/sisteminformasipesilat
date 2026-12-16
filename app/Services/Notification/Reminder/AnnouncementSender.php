<?php

namespace App\Services\Notification\Reminder;

use App\Models\ScheduledNotification;
use App\Models\ScheduledNotificationException;
use App\Models\ScheduledNotificationRun;
use App\Services\Notification\ChannelResult;
use App\Services\Notification\Channels\WhatsAppChannel;
use App\Services\Notification\Schedule\MessageTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengirim pengumuman: libur satu tanggal dan perubahan jam/tempat.
 *
 * Dipakai tombol di halaman detail (libur/perubahan) dan retry otomatis di
 * runner. Tidak ada ketergantungan pada id pesan WhatsApp.
 */
class AnnouncementSender
{
    public function __construct(
        private readonly WhatsAppChannel $channel,
        private readonly MessageTemplate $template,
        private readonly ReminderCalculator $calculator,
    ) {}

    public function announceHoliday(ScheduledNotificationException $exception): ChannelResult
    {
        return $this->announce($exception, 'holiday');
    }

    public function announceChange(ScheduledNotificationException $exception): ChannelResult
    {
        return $this->announce($exception, 'change');
    }

    /**
     * Kirim pesan percobaan (memakai template pengingat jadwal).
     */
    public function sendTest(ScheduledNotification $schedule, string $text): ChannelResult
    {
        $targets = $schedule->chatIds();

        if ($targets === []) {
            return ChannelResult::failure('whatsapp', null, 'Jadwal tidak memiliki chat target.');
        }

        [$successes, $failures] = $this->deliver($targets, $text);

        Log::channel('cron')->info('Pesan percobaan jadwal dikirim', [
            'schedule' => $schedule->code,
            'targets' => array_column($successes, 'target'),
            'failed_targets' => array_column($failures, 'target'),
        ]);

        if ($successes === []) {
            return ChannelResult::failure('whatsapp', null, $this->errorText($failures));
        }

        return ChannelResult::success('whatsapp', null, $successes[0]['external_id'] ?? '');
    }

    private function announce(ScheduledNotificationException $exception, string $kind): ChannelResult
    {
        $schedule = ScheduledNotification::withTrashed()->find($exception->scheduled_notification_id);

        if (! $schedule) {
            return ChannelResult::failure('whatsapp', null, 'Jadwal tidak ditemukan.');
        }

        $targets = $schedule->chatIds();

        if ($targets === []) {
            return ChannelResult::failure('whatsapp', null, 'Jadwal tidak memiliki chat target.');
        }

        $date = CarbonImmutable::parse($exception->activity_date->toDateString(), $this->timezone());
        $effective = $this->calculator->effectiveFor($schedule, $date);
        $activityAt = $date->setTimeFromTimeString($effective['time'].':00');

        $template = $kind === 'change'
            ? $this->template->changeMessage($schedule)
            : $this->template->holidayMessage($schedule);

        $text = $this->template->render(
            $template,
            $this->template->values(
                $schedule,
                $activityAt,
                (string) ($exception->note ?? ''),
                $effective['location'],
                $effective['end_time'],
            ),
        );

        [$successes, $failures] = $this->deliver($targets, $text);

        if ($successes === []) {
            $error = $this->errorText($failures);

            $exception->forceFill([
                'announce_attempts' => (int) $exception->announce_attempts + 1,
                'change_announced_at' => $kind === 'change' ? $exception->change_announced_at : $exception->change_announced_at,
            ])->save();

            Log::channel('cron')->error('Pengumuman jadwal gagal dikirim', [
                'schedule' => $schedule->code,
                'date' => $exception->activity_date?->format('Y-m-d'),
                'kind' => $kind,
                'error' => $error,
            ]);

            return ChannelResult::failure('whatsapp', null, $error);
        }

        $primary = $successes[0];

        $exception->forceFill($kind === 'change'
            ? ['change_announced_at' => now(), 'announce_attempts' => 0]
            : [
                'announced_at' => now(),
                'announcement_message_id' => $primary['external_id'] ?? null,
                'announce_attempts' => 0,
            ])->save();

        Log::channel('cron')->info('Pengumuman jadwal terkirim', [
            'schedule' => $schedule->code,
            'date' => $exception->activity_date?->format('Y-m-d'),
            'kind' => $kind,
            'targets' => array_column($successes, 'target'),
            'failed_targets' => array_column($failures, 'target'),
        ]);

        return ChannelResult::success('whatsapp', null, $primary['external_id'] ?? '');
    }

    /**
     * @param  array<int, string>  $targets
     * @return array{0: array<int, array{target: string, external_id: string}>, 1: array<int, array{target: string, error: string}>}
     */
    private function deliver(array $targets, string $text): array
    {
        $successes = [];
        $failures = [];

        foreach (array_values(array_unique($targets)) as $chatId) {
            try {
                $result = $this->channel->sendTo($chatId, $text);
            } catch (Throwable $e) {
                $failures[] = ['target' => $chatId, 'error' => $e->getMessage()];

                continue;
            }

            if (! $result->success) {
                $failures[] = ['target' => $chatId, 'error' => (string) ($result->error ?? 'tanpa keterangan')];

                continue;
            }

            $successes[] = ['target' => $chatId, 'external_id' => (string) $result->externalId];
        }

        return [$successes, $failures];
    }

    /**
     * @param  array<int, array{target: string, error: string}>  $failures
     */
    private function errorText(array $failures): string
    {
        return implode(' | ', array_map(
            fn (array $failure) => $failure['target'].': '.$failure['error'],
            $failures,
        ));
    }

    private function timezone(): string
    {
        return (string) config('notifications.schedules.timezone', config('app.timezone', 'Asia/Jakarta'));
    }
}
