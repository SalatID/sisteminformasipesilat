<?php

namespace App\Console\Commands;

use App\Models\AttendanceMedia;
use App\Services\Notification\Media\MediaCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Membersihkan cache media dokumentasi latihan.
 *
 * Aturan retensi (keputusan K3):
 *   - status `sent`   → file & baris dihapus setelah `cache_sent_days` (default 1 hari)
 *   - status lainnya  → file & baris dihapus setelah `cache_failed_days` (default 7 hari)
 *   - file yatim (tidak punya baris) → dihapus setelah `cache_failed_days`
 *
 * Jalankan `--dry-run` untuk melihat rencana tanpa menghapus apa pun.
 */
class CleanupAttendanceMediaCommand extends Command
{
    protected $signature = 'attendance:media:cleanup
                            {--dry-run : Tampilkan rencana pembersihan tanpa menghapus}';

    protected $description = 'Hapus cache media dokumentasi latihan yang sudah kedaluwarsa';

    public function handle(MediaCache $cache): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! Schema::hasTable('attendance_media')) {
            $this->warn('Tabel attendance_media belum ada. Jalankan `php artisan migrate` lebih dulu.');

            return self::SUCCESS;
        }

        $sentDays = max(0, (int) config('notifications.media.cache_sent_days', 1));
        $failedDays = max(0, (int) config('notifications.media.cache_failed_days', 7));

        $sentCutoff = now()->subDays($sentDays);
        $failedCutoff = now()->subDays($failedDays);

        $stats = [
            'sent' => 0,
            'stale' => 0,
            'orphan' => 0,
            'files' => 0,
            'bytes' => 0,
        ];

        // ── 1. Terkirim: hapus setelah cache_sent_days
        $sentRows = AttendanceMedia::query()
            ->where('status', AttendanceMedia::STATUS_SENT)
            ->where(function ($query) use ($sentCutoff) {
                $query->where('sent_at', '<=', $sentCutoff)
                    ->orWhere(function ($inner) use ($sentCutoff) {
                        $inner->whereNull('sent_at')->where('updated_at', '<=', $sentCutoff);
                    });
            })
            ->get();

        foreach ($sentRows as $row) {
            $stats['sent']++;
            $this->purge($cache, $row, $dryRun, $stats);
        }

        // ── 2. Belum terkirim / gagal / partial: hapus setelah cache_failed_days
        $staleRows = AttendanceMedia::query()
            ->whereIn('status', [
                AttendanceMedia::STATUS_PENDING,
                AttendanceMedia::STATUS_DOWNLOADED,
                AttendanceMedia::STATUS_PARTIAL,
                AttendanceMedia::STATUS_FAILED,
                AttendanceMedia::STATUS_SKIPPED,
            ])
            ->where('updated_at', '<=', $failedCutoff)
            ->get();

        foreach ($staleRows as $row) {
            $stats['stale']++;
            $this->purge($cache, $row, $dryRun, $stats);
        }

        // ── 3. File yatim (tidak direferensikan baris mana pun)
        $referenced = AttendanceMedia::query()
            ->whereNotNull('path')
            ->pluck('path')
            ->map(fn (string $path) => str_replace('\\', '/', $path))
            ->all();

        $referenced = array_flip($referenced);

        foreach ($cache->allFiles() as $file) {
            if (isset($referenced[$cache->relativePath($file)])) {
                continue;
            }

            $modified = @filemtime($file);

            if ($modified === false || $modified > $failedCutoff->getTimestamp()) {
                continue;
            }

            $stats['orphan']++;

            if (! $dryRun) {
                $cache->delete($file);
            }
        }

        $stats['files'] = $stats['sent'] + $stats['stale'] + $stats['orphan'];

        $this->table(
            ['Kategori', 'Jumlah'],
            [
                ['Terkirim (kedaluwarsa)', $stats['sent']],
                ['Gagal/belum terkirim (kedaluwarsa)', $stats['stale']],
                ['File yatim', $stats['orphan']],
                ['Total dihapus', $stats['files']],
            ],
        );

        if ($dryRun) {
            $this->comment('Mode --dry-run: tidak ada file atau baris yang dihapus.');
        } else {
            $this->info("Selesai. {$stats['files']} item dibersihkan.");
        }

        return self::SUCCESS;
    }

    /**
     * Hapus file cache + baris database untuk satu lampiran.
     *
     * @param  array<string, int>  $stats
     */
    private function purge(MediaCache $cache, AttendanceMedia $row, bool $dryRun, array &$stats): void
    {
        $path = $cache->absolutePath($row->path);

        if ($path !== null && is_file($path)) {
            $stats['bytes'] += (int) @filesize($path);

            if (! $dryRun) {
                $cache->delete($path);
            }
        }

        if (! $dryRun) {
            $row->delete();
        }
    }
}
