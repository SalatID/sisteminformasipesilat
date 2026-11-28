<?php

namespace App\Services\Notification\Media;

/**
 * Menyimpan hasil resolusi satu lampiran dokumentasi latihan.
 */
class MediaItem
{
    public const STATUS_DOWNLOADED = 'downloaded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    public function __construct(
        public readonly string $sourceUrl,
        public readonly ?string $driveFileId,
        public readonly ?string $kind,        // image|video
        public readonly ?string $mime,
        public readonly ?int $sizeBytes,
        public readonly ?string $path,        // path absolut di cache
        public readonly string $status,
        public readonly ?string $error = null,
    ) {}

    public static function skipped(string $sourceUrl, ?string $driveFileId, string $reason): self
    {
        return new self($sourceUrl, $driveFileId, null, null, null, null, self::STATUS_SKIPPED, $reason);
    }

    public static function failed(string $sourceUrl, ?string $driveFileId, string $reason): self
    {
        return new self($sourceUrl, $driveFileId, null, null, null, null, self::STATUS_FAILED, $reason);
    }

    public static function downloaded(
        string $sourceUrl,
        string $driveFileId,
        string $kind,
        string $mime,
        int $sizeBytes,
        string $path,
    ): self {
        return new self($sourceUrl, $driveFileId, $kind, $mime, $sizeBytes, $path, self::STATUS_DOWNLOADED);
    }

    public function isDownloaded(): bool
    {
        return $this->status === self::STATUS_DOWNLOADED;
    }

    public function isImage(): bool
    {
        return $this->kind === 'image';
    }

    public function isVideo(): bool
    {
        return $this->kind === 'video';
    }
}
