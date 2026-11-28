<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu lampiran dokumentasi latihan (foto/video) hasil unduhan dari Google Drive.
 *
 * Status:
 *   pending    - baris dibuat, belum diunduh
 *   downloaded - file ada di cache, belum terkirim
 *   sent       - terkirim ke semua provider target
 *   partial    - terkirim ke sebagian provider
 *   failed     - gagal unduh/validasi
 *   skipped    - melebihi batas jumlah/ukuran/total (tidak ada file)
 */
class AttendanceMedia extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_DOWNLOADED = 'downloaded';

    public const STATUS_SENT = 'sent';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'attendance_id',
        'drive_file_id',
        'source_url',
        'kind',
        'mime',
        'size_bytes',
        'path',
        'status',
        'attempts',
        'sent_channels',
        'error',
        'sent_at',
        'failed_at',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'attempts' => 'integer',
        'sent_channels' => 'array',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
