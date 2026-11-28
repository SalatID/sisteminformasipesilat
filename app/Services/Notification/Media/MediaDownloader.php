<?php

namespace App\Services\Notification\Media;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengunduh satu lampiran dari Google Drive ke cache lokal.
 *
 * Batas ukuran ditegakkan SEBELUM isi file ditulis ke disk bila server
 * menyertakan `Content-Length`; bila tidak, setelah badan respons diterima.
 * MIME ditentukan dari isi file, bukan dari ekstensi atau header respons.
 */
class MediaDownloader
{
    /** MIME yang boleh dikirim sebagai media + ekstensi simpan. */
    private const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/3gpp' => '3gp',
        'video/webm' => 'webm',
        'video/x-m4v' => 'm4v',
    ];

    public function __construct(
        private readonly DriveLinkResolver $resolver,
        private readonly MediaCache $cache,
        private readonly ?ImageOptimizer $optimizer = null,
    ) {}

    /**
     * Unduh link Drive menjadi file cache.
     */
    public function download(string $sourceUrl, string $driveFileId): MediaItem
    {
        $cached = $this->cache->find($driveFileId);

        if ($cached !== null) {
            return $this->describeCached($sourceUrl, $driveFileId, $cached);
        }

        $maxBytes = (int) config('notifications.media.max_bytes', 10 * 1024 * 1024);
        $timeout = (int) config('notifications.media.timeout', 120);

        try {
            $response = Http::timeout($timeout)
                ->withOptions(['allow_redirects' => ['max' => 5, 'strict' => false]])
                ->get($this->resolver->downloadUrl($driveFileId));
        } catch (Throwable $e) {
            return $this->fail($sourceUrl, $driveFileId, 'Gagal mengunduh: '.$e->getMessage());
        }

        if (! $response->successful()) {
            return $this->fail($sourceUrl, $driveFileId, 'HTTP '.$response->status());
        }

        $declared = (int) ($response->header('Content-Length') ?: 0);

        if ($declared > $maxBytes) {
            return MediaItem::skipped(
                $sourceUrl,
                $driveFileId,
                'Ukuran '.$this->humanBytes($declared).' melebihi batas'
            );
        }

        $body = $response->body();
        $size = strlen($body);

        if ($size === 0) {
            return $this->fail($sourceUrl, $driveFileId, 'Badan respons kosong');
        }

        if ($size > $maxBytes) {
            return MediaItem::skipped(
                $sourceUrl,
                $driveFileId,
                'Ukuran '.$this->humanBytes($size).' melebihi batas'
            );
        }

        $mime = $this->detectMime($body);

        if ($mime === null || ! isset(self::ALLOWED_MIME[$mime])) {
            return MediaItem::skipped(
                $sourceUrl,
                $driveFileId,
                'Jenis file tidak didukung ('.($mime ?? 'tidak dikenal').')'
            );
        }

        // Kecilkan foto agar WhatsApp tidak mengirimnya sebagai HD.
        $optimized = $this->optimizer()->optimize($body, $mime);

        if ($optimized !== null) {
            $body = $optimized['bytes'];
            $mime = $optimized['mime'];
            $size = strlen($body);
        }

        $this->cache->ensureDirectory();
        $path = $this->cache->pathFor($driveFileId, self::ALLOWED_MIME[$mime]);

        if (@file_put_contents($path, $body) === false) {
            return $this->fail($sourceUrl, $driveFileId, 'Gagal menulis file ke cache');
        }

        return MediaItem::downloaded(
            $sourceUrl,
            $driveFileId,
            str_starts_with($mime, 'video/') ? 'video' : 'image',
            $mime,
            $size,
            $path,
        );
    }

    /**
     * Tentukan MIME dari isi file.
     */
    public function detectMime(string $body): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'notifmedia');

        if ($tmp === false) {
            return null;
        }

        try {
            if (@file_put_contents($tmp, $body) === false) {
                return null;
            }

            $mime = @mime_content_type($tmp);

            if (! is_string($mime) || $mime === '') {
                $mime = null;
            }

            if ($mime === 'image/jpg') {
                $mime = 'image/jpeg';
            }

            if ($mime !== null && isset(self::ALLOWED_MIME[$mime])) {
                return $mime;
            }

            // Sebagian berkas MP4 dikenali sebagai application/octet-stream.
            // Periksa kotak `ftyp` pada header (byte 4-7) sebagai cadangan.
            if ($mime === null || $mime === 'application/octet-stream') {
                if (strlen($body) > 12 && substr($body, 4, 4) === 'ftyp') {
                    $brand = substr($body, 8, 4);

                    return $brand === 'qt  ' ? 'video/quicktime' : 'video/mp4';
                }
            }

            return $mime;
        } finally {
            @unlink($tmp);
        }
    }

    private function describeCached(string $sourceUrl, string $driveFileId, string $path): MediaItem
    {
        $size = (int) @filesize($path);
        $mime = @mime_content_type($path) ?: null;

        if ($mime === 'image/jpg') {
            $mime = 'image/jpeg';
        }

        $kind = $mime !== null && str_starts_with($mime, 'video/') ? 'video' : 'image';

        return MediaItem::downloaded($sourceUrl, $driveFileId, $kind, (string) $mime, $size, $path);
    }

    private function optimizer(): ImageOptimizer
    {
        return $this->optimizer ?? new ImageOptimizer;
    }

    private function fail(string $sourceUrl, string $driveFileId, string $error): MediaItem
    {
        Log::channel('cron')->warning('Media download failed', [
            'drive_file_id' => $driveFileId,
            'error' => $error,
        ]);

        return MediaItem::failed($sourceUrl, $driveFileId, $error);
    }

    private function humanBytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 1).' MB';
    }
}
