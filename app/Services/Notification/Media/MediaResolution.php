<?php

namespace App\Services\Notification\Media;

/**
 * Hasil lengkap resolusi media untuk satu laporan absensi.
 */
class MediaResolution
{
    /**
     * @param  array<int, MediaItem>  $items  semua item yang dicoba (termasuk gagal/skipped)
     * @param  array<int, string>  $links  link yang harus ditampilkan di teks laporan
     */
    public function __construct(
        public readonly array $items,
        public readonly array $links,
    ) {}

    public static function empty(): self
    {
        return new self([], []);
    }

    /**
     * Item yang siap dikirim sebagai media.
     *
     * @return array<int, MediaItem>
     */
    public function sendable(): array
    {
        return array_values(array_filter($this->items, fn (MediaItem $item) => $item->isDownloaded()));
    }

    public function photoCount(): int
    {
        return count(array_filter($this->sendable(), fn (MediaItem $item) => $item->isImage()));
    }

    public function videoCount(): int
    {
        return count(array_filter($this->sendable(), fn (MediaItem $item) => $item->isVideo()));
    }

    public function hasMedia(): bool
    {
        return $this->sendable() !== [];
    }

    /**
     * Baris ringkasan untuk teks laporan.
     *
     * Bentuknya menyesuaikan isi dokumentasi:
     *   "Dokumentasi: 2 foto"
     *   "Dokumentasi: 1 video"
     *   "Dokumentasi: 1 foto dan 2 video"
     */
    public function summaryLine(): ?string
    {
        $photo = $this->photoCount();
        $video = $this->videoCount();

        if ($photo === 0 && $video === 0) {
            return null;
        }

        $parts = [];

        if ($photo > 0) {
            $parts[] = $photo.' foto';
        }

        if ($video > 0) {
            $parts[] = $video.' video';
        }

        return 'Dokumentasi: '.implode(' dan ', $parts);
    }

    public function totalBytes(): int
    {
        return (int) array_sum(array_map(
            fn (MediaItem $item) => (int) ($item->sizeBytes ?? 0),
            $this->sendable()
        ));
    }
}
