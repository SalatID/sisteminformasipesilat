<?php

namespace App\Services\Notification\Media;

use Illuminate\Support\Facades\File;

/**
 * Menentukan lokasi file cache dokumentasi latihan dan membersihkannya.
 *
 * Cache bersifat privat (storage/app), tidak pernah diekspos sebagai URL
 * publik. Nama file deterministik dari sha1(drive_file_id) agar file yang sama
 * tidak diunduh dua kali.
 */
class MediaCache
{
    public function basePath(): string
    {
        $relative = (string) config('notifications.media.cache_path', 'attendance_media');

        return $this->normalize(storage_path('app/'.trim($relative, '/\\')));
    }

    public function ensureDirectory(): string
    {
        $path = $this->basePath();

        if (! File::isDirectory($path)) {
            File::makeDirectory($path, 0755, true);
        }

        return $path;
    }

    /**
     * Nama file deterministik untuk sebuah drive file id + ekstensi.
     */
    public function fileName(string $driveFileId, string $extension): string
    {
        return sha1($driveFileId).'.'.ltrim($extension, '.');
    }

    public function pathFor(string $driveFileId, string $extension): string
    {
        return $this->basePath().'/'.$this->fileName($driveFileId, $extension);
    }

    /**
     * Cari file yang sudah ada di cache untuk drive file id tertentu.
     */
    public function find(string $driveFileId): ?string
    {
        $matches = glob($this->basePath().'/'.sha1($driveFileId).'.*') ?: [];

        foreach ($matches as $match) {
            if (is_file($match)) {
                return $this->normalize($match);
            }
        }

        return null;
    }

    /**
     * Path relatif terhadap storage/app (untuk disimpan di kolom `path`).
     */
    public function relativePath(string $absolutePath): string
    {
        $base = $this->normalize(storage_path('app')).'/';
        $normalized = $this->normalize($absolutePath);

        return str_starts_with($normalized, $base)
            ? substr($normalized, strlen($base))
            : $normalized;
    }

    public function absolutePath(?string $relativePath): ?string
    {
        if ($relativePath === null || $relativePath === '') {
            return null;
        }

        return $this->normalize(storage_path('app/'.ltrim($relativePath, '/\\')));
    }

    public function delete(?string $absolutePath): bool
    {
        if ($absolutePath === null || ! is_file($absolutePath)) {
            return false;
        }

        return @unlink($absolutePath);
    }

    /**
     * Semua file di folder cache (untuk deteksi file yatim).
     *
     * @return array<int, string>
     */
    public function allFiles(): array
    {
        if (! File::isDirectory($this->basePath())) {
            return [];
        }

        return array_values(array_map(
            fn (string $path) => $this->normalize($path),
            array_filter(glob($this->basePath().'/*') ?: [], 'is_file')
        ));
    }

    public function totalBytes(): int
    {
        $total = 0;

        foreach ($this->allFiles() as $file) {
            $total += (int) @filesize($file);
        }

        return $total;
    }

    /**
     * Samakan separator agar path dapat dibandingkan lintas OS.
     */
    private function normalize(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
