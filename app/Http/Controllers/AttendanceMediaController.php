<?php

namespace App\Http\Controllers;

use App\Models\AttendanceMedia;
use App\Services\Notification\Media\MediaCache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Menyajikan file cache dokumentasi latihan ke pengguna yang sudah login.
 *
 * Cache berada di storage/app (privat), jadi tidak bisa diakses lewat URL
 * publik. Route ini wajib berada di dalam middleware `auth`.
 */
class AttendanceMediaController extends Controller
{
    public function show(AttendanceMedia $media, MediaCache $cache): BinaryFileResponse
    {
        $path = $cache->absolutePath($media->path);

        abort_if($path === null || ! is_file($path), 404, 'Media tidak ditemukan.');

        // Pastikan file benar-benar berada di dalam folder cache (anti path traversal).
        $relative = $cache->relativePath($path);
        $base = trim((string) config('notifications.media.cache_path', 'attendance_media'), '/\\');

        abort_unless(str_starts_with($relative, $base.'/'), 404, 'Media tidak ditemukan.');

        return response()->file($path);
    }
}
