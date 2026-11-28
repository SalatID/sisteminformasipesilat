<?php

namespace App\Services\Notification\Media;

use App\Models\Attendance;

/**
 * Mengubah daftar link di `attendances.attendance_image` menjadi:
 *   - item media yang siap dikirim (maks N file, total M byte), dan
 *   - daftar link yang harus tetap ditampilkan sebagai teks.
 *
 * Tidak menyentuh database; pemanggil (dispatcher) yang menyimpan status.
 */
class MediaResolver
{
    public function __construct(
        private readonly DriveLinkResolver $resolver,
        private readonly MediaDownloader $downloader,
    ) {}

    public function resolve(Attendance $attendance): MediaResolution
    {
        if (! (bool) config('notifications.media.enabled', true)) {
            return MediaResolution::empty();
        }

        $links = $this->resolver->splitLinks($attendance->attendance_image);

        if ($links === []) {
            return MediaResolution::empty();
        }

        $maxFiles = max(1, (int) config('notifications.media.max_files', 5));
        $maxTotal = max(1, (int) config('notifications.media.max_total_bytes', 25 * 1024 * 1024));

        $items = [];
        $fallback = [];
        $seenIds = [];
        $attempts = 0;
        $totalBytes = 0;

        foreach ($links as $link) {
            $fileId = $this->resolver->resolveFileId($link);

            if ($fileId === null) {
                $items[] = MediaItem::skipped($link, null, 'Bukan link Google Drive yang didukung');
                $fallback[] = $link;

                continue;
            }

            if (isset($seenIds[$fileId])) {
                // Link duplikat: cukup tampil sekali sebagai link.
                continue;
            }

            $seenIds[$fileId] = true;

            if ($attempts >= $maxFiles) {
                $items[] = MediaItem::skipped($link, $fileId, 'Melebihi batas '.$maxFiles.' lampiran');
                $fallback[] = $link;

                continue;
            }

            $attempts++;

            $item = $this->downloader->download($link, $fileId);

            if (! $item->isDownloaded()) {
                $items[] = $item;
                $fallback[] = $link;

                continue;
            }

            $size = (int) ($item->sizeBytes ?? 0);

            if ($totalBytes + $size > $maxTotal) {
                $this->deleteFile($item);
                $items[] = MediaItem::skipped($link, $fileId, 'Melebihi batas total ukuran laporan');
                $fallback[] = $link;

                continue;
            }

            $totalBytes += $size;
            $items[] = $item;
        }

        return new MediaResolution($items, array_values($fallback));
    }

    private function deleteFile(MediaItem $item): void
    {
        if ($item->path !== null && is_file($item->path)) {
            @unlink($item->path);
        }
    }
}
