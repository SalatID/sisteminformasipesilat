<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu pengingat milik jadwal latihan.
 *
 * `offset_minutes` = jarak kirim terhadap waktu latihan:
 *   10080 = H-7, 1440 = H-1, 360 = H-6 jam, 60 = H-1 jam.
 */
class ScheduledNotificationReminder extends Model
{
    use HasFactory, HasUuids;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'scheduled_notification_id',
        'offset_minutes',
        'sort_order',
    ];

    protected $casts = [
        'offset_minutes' => 'integer',
        'sort_order' => 'integer',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ScheduledNotification::class, 'scheduled_notification_id');
    }

    /**
     * Label tampilan: "H-7", "H-1", "H-6 jam", "H-30 menit".
     */
    public function label(): string
    {
        $minutes = max(1, (int) $this->offset_minutes);

        if ($minutes % 1440 === 0) {
            return 'H-'.intdiv($minutes, 1440);
        }

        if ($minutes % 60 === 0) {
            return 'H-'.intdiv($minutes, 60).' jam';
        }

        return 'H-'.$minutes.' menit';
    }
}
