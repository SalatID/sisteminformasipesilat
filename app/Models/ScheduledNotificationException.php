<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengecualian satu tanggal latihan: jam/tempat berubah, libur, atau
 * tanggal tambahan di luar pola.
 */
class ScheduledNotificationException extends Model
{
    use HasFactory, HasUuids;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'scheduled_notification_id',
        'activity_date',
        'training_time',
        'end_time',
        'location',
        'note',
        'is_extra',
        'cancelled_at',
        'cancel_source',
        'cancelled_by',
        'announced_at',
        'announcement_message_id',
        'announce_attempts',
        'change_announced_at',
    ];

    protected $casts = [
        'activity_date' => 'date',
        'is_extra' => 'boolean',
        'cancelled_at' => 'datetime',
        'announced_at' => 'datetime',
        'change_announced_at' => 'datetime',
        'announce_attempts' => 'integer',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ScheduledNotification::class, 'scheduled_notification_id');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Kode publik tanggal ini, mis. `TCFIR-20261216`.
     */
    public function publicCode(): string
    {
        return (string) $this->schedule?->code.'-'.$this->activity_date?->format('Ymd');
    }
}
