<?php

namespace App\Services\Notification;

use App\Models\Attendance;
use App\Models\AttendanceMedia;
use App\Services\Notification\Contracts\NotificationChannel;
use App\Services\Notification\Media\MediaCache;
use App\Services\Notification\Media\MediaItem;
use App\Services\Notification\Media\MediaResolution;
use App\Services\Notification\Media\MediaResolver;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Mengirim laporan absensi satu unit ke provider yang belum sukses, dan
 * menandai `is_notif_send` HANYA jika semua provider aktif sukses.
 *
 * Dokumentasi latihan (foto/video di Google Drive) dikirim sebagai media
 * asli. Link hanya dipakai sebagai fallback bila media tidak bisa dikirim.
 *
 * Alur per provider:
 *   1. Bila teks > batas caption, kirim teks lebih dulu (dengan mention).
 *   2. Kirim media; caption menempel pada media pertama yang BERHASIL.
 *   3. Bila tidak ada satu pun media terkirim, susulkan link sebagai teks.
 *   4. Provider dianggap sukses bila teks laporan (atau caption) sampai.
 *
 * Memperbaiki T-08: kode lama menandai terkirim tanpa memeriksa hasil.
 */
class AttendanceReportDispatcher
{
    public function __construct(
        private readonly NotificationManager $manager,
        private readonly AttendanceMessageBuilder $builder,
        private readonly MediaResolver $mediaResolver,
    ) {}

    /**
     * Provider aktif yang belum pernah sukses untuk attendance ini.
     *
     * @return array<int, string>
     */
    public function pendingProviders(Attendance $attendance): array
    {
        $active = $this->manager->activeProviders();
        $sent = (array) ($attendance->notif_sent_channels ?? []);

        return array_values(array_diff($active, $sent));
    }

    /**
     * Kirim laporan; kembalikan ringkasan pengiriman.
     *
     * @return array{success: bool, results: array<int, ChannelResult>, skipped: bool}
     */
    public function dispatch(Attendance $attendance, bool $force = false): array
    {
        $pending = $this->pendingProviders($attendance);

        if ($pending === [] && ! $force) {
            return ['success' => true, 'results' => [], 'skipped' => true];
        }

        $targets = $force
            ? array_values(array_unique(array_merge($pending, $this->manager->activeProviders())))
            : $pending;

        if ($targets === []) {
            return ['success' => true, 'results' => [], 'skipped' => true];
        }

        $supportMentions = $this->manager->supportsMentions();

        // null = media tidak dipakai; pakai perilaku lama (semua link di teks).
        $resolution = $this->resolveMedia($attendance);

        [$report, $plainReport] = $this->buildReports($attendance, $supportMentions, $resolution);

        $sendable = $resolution?->sendable() ?? [];

        if ($sendable === []) {
            $results = $this->manager->send(
                $report['text'],
                $report['mentions'],
                $targets,
                $plainReport['text'],
            );
        } else {
            $results = [];

            foreach ($targets as $provider) {
                $results[] = $this->dispatchToProvider($provider, $report, $plainReport, $sendable);
            }
        }

        $succeeded = $this->manager->succeededProviders($results);
        $failed = array_values(array_diff($targets, $succeeded));

        // Simpan provider yang sukses (per provider, bukan per attendance).
        $sentNow = array_values(array_unique(array_merge((array) ($attendance->notif_sent_channels ?? []), $succeeded)));

        $allActiveDone = array_diff($this->manager->activeProviders(), $sentNow) === [];

        $attendance->notif_sent_channels = $sentNow;
        $attendance->is_notif_send = $allActiveDone;   // T-08: hanya true bila semua provider aktif sukses
        $attendance->save();

        if ($resolution !== null) {
            $this->persistMedia($attendance, $resolution, $succeeded, $targets);
        }

        Log::channel('cron')->info('Attendance report dispatched', [
            'attendance_id' => $attendance->id,
            'targets' => $targets,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'media_sent' => count($sendable),
            'is_notif_send' => $attendance->is_notif_send,
        ]);

        return [
            'success' => $failed === [],
            'results' => $results,
            'skipped' => false,
        ];
    }

    /**
     * Susun teks laporan ber-tag dan polos.
     *
     * @return array{0: array{text: string, mentions: array<int, string>}, 1: array{text: string, mentions: array<int, string>}}
     */
    private function buildReports(Attendance $attendance, bool $supportMentions, ?MediaResolution $resolution): array
    {
        if ($resolution === null) {
            return [
                $this->builder->buildAttendanceReport($attendance, $supportMentions),
                $this->builder->buildAttendanceReport($attendance, false, false),
            ];
        }

        $summary = $resolution->summaryLine();

        return [
            $this->builder->buildAttendanceReport(
                $attendance,
                $supportMentions,
                null,
                $resolution->links,
                $summary,
            ),
            $this->builder->buildAttendanceReport(
                $attendance,
                false,
                false,
                $resolution->links,
                $summary,
            ),
        ];
    }

    /**
     * Resolusi media. Null berarti "jangan pakai media" (nonaktif atau gagal
     * total), sehingga teks kembali ke perilaku lama dengan semua link.
     */
    private function resolveMedia(Attendance $attendance): ?MediaResolution
    {
        if (! (bool) config('notifications.media.enabled', true)) {
            return null;
        }

        try {
            return $this->mediaResolver->resolve($attendance);
        } catch (Throwable $e) {
            Log::channel('cron')->error('Media resolution failed', [
                'attendance_id' => $attendance->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Kirim teks + media ke satu provider sesuai alur 4 langkah.
     *
     * @param  array{text: string, mentions: array<int, string>}  $report
     * @param  array{text: string, mentions: array<int, string>}  $plainReport
     * @param  array<int, MediaItem>  $sendable
     */
    private function dispatchToProvider(
        string $provider,
        array $report,
        array $plainReport,
        array $sendable,
    ): ChannelResult {
        $channel = $this->manager->channel($provider);

        $text = $channel->supportsMentions() ? $report['text'] : $plainReport['text'];
        $mentions = $channel->supportsMentions() ? $report['mentions'] : [];

        $captionMax = max(1, (int) config('notifications.media.caption_max', 1024));
        $textFirst = mb_strlen($text) > $captionMax;
        $textDelivered = false;

        if ($textFirst) {
            $sent = $this->safeSend($channel, $provider, $text, $mentions);

            if (! $sent->success) {
                return $sent;
            }

            $textDelivered = true;
        }

        $caption = $textDelivered ? null : $text;

        $mediaResults = $this->manager->sendMedia($provider, $sendable, $caption, $mentions);
        $mediaOk = count(array_filter($mediaResults, fn (ChannelResult $r) => $r->success));

        if ($mediaOk > 0) {
            return ChannelResult::success($provider);
        }

        // Tidak ada media yang berhasil: susulkan link sebagai teks.
        $links = $this->builder->formatMediaLinks(
            array_map(fn (MediaItem $item) => $item->sourceUrl, $sendable)
        );

        if ($textDelivered) {
            // Teks laporan sudah sampai; cukup susulkan link (kegagalan
            // susulan tidak membatalkan laporan yang sudah terkirim).
            $this->safeSend($channel, $provider, $links, $mentions);

            return ChannelResult::success($provider);
        }

        return $this->safeSend($channel, $provider, $text."\n\n".$links, $mentions);
    }

    /**
     * Kirim teks dengan penanganan exception seragam.
     *
     * @param  array<int, string>  $mentions
     */
    private function safeSend(NotificationChannel $channel, string $provider, string $text, array $mentions): ChannelResult
    {
        try {
            return $channel->send($text, $mentions);
        } catch (Throwable $e) {
            Log::channel('cron')->error("Notification channel {$provider} exception", [
                'error' => $e->getMessage(),
            ]);

            return ChannelResult::failure($provider, null, $e->getMessage());
        }
    }

    /**
     * Simpan status tiap lampiran agar bisa dipakai retensi cache.
     *
     * @param  array<int, string>  $succeeded  provider yang sukses
     * @param  array<int, string>  $targets  provider yang dituju pada run ini
     */
    private function persistMedia(Attendance $attendance, MediaResolution $resolution, array $succeeded, array $targets): void
    {
        if ($resolution->items === []) {
            return;
        }

        if (! Schema::hasTable('attendance_media')) {
            return;
        }

        $allTargetsDone = $targets !== [] && array_diff($targets, $succeeded) === [];
        $anySuccess = $succeeded !== [];

        foreach ($resolution->items as $item) {
            // Item tanpa drive_file_id (link asing) tidak perlu dilacak.
            if ($item->driveFileId === null) {
                continue;
            }

            try {
                $row = AttendanceMedia::firstOrNew([
                    'attendance_id' => $attendance->id,
                    'drive_file_id' => $item->driveFileId,
                ]);

                $row->source_url = $item->sourceUrl;

                if ($item->isDownloaded()) {
                    $row->kind = $item->kind;
                    $row->mime = $item->mime;
                    $row->size_bytes = $item->sizeBytes;
                    $row->path = $item->path !== null
                        ? app(MediaCache::class)->relativePath($item->path)
                        : null;
                    $row->error = null;

                    if ($allTargetsDone && $anySuccess) {
                        $row->status = AttendanceMedia::STATUS_SENT;
                        $row->sent_at = now();
                        $row->failed_at = null;
                        $row->sent_channels = array_values(array_unique(array_merge(
                            (array) ($row->sent_channels ?? []),
                            $succeeded,
                        )));
                    } elseif ($anySuccess) {
                        $row->status = AttendanceMedia::STATUS_PARTIAL;
                        $row->sent_channels = array_values(array_unique(array_merge(
                            (array) ($row->sent_channels ?? []),
                            $succeeded,
                        )));
                    } else {
                        $row->status = AttendanceMedia::STATUS_DOWNLOADED;
                        $row->attempts = (int) $row->attempts + 1;
                    }
                } else {
                    // failed / skipped: tidak ada file untuk dikirim.
                    $row->status = $item->status === MediaItem::STATUS_SKIPPED
                        ? AttendanceMedia::STATUS_SKIPPED
                        : AttendanceMedia::STATUS_FAILED;
                    $row->error = $item->error;
                    $row->failed_at = now();
                    $row->attempts = (int) $row->attempts + 1;
                }

                $row->save();
            } catch (Throwable $e) {
                Log::channel('cron')->warning('Gagal menyimpan status media', [
                    'attendance_id' => $attendance->id,
                    'drive_file_id' => $item->driveFileId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
