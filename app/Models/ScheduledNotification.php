<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Jadwal latihan tetap: hari + jam latihan, tempat, template pesan, dan
 * daftar pengingat (lihat `ScheduledNotificationReminder`).
 */
class ScheduledNotification extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'location',
        'message',
        'holiday_message',
        'change_message',
        'time',
        'end_time',
        'days_of_week',
        'start_date',
        'end_date',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'days_of_week' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function runs(): HasMany
    {
        return $this->hasMany(ScheduledNotificationRun::class);
    }

    /**
     * Semua chat tujuan (grup TC, nomor pelatih, dst).
     */
    public function targets(): HasMany
    {
        return $this->hasMany(ScheduledNotificationTarget::class)
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    /**
     * Pengingat (H-7, H-1, H-6 jam, dst), urut dari yang paling awal.
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(ScheduledNotificationReminder::class)
            ->orderByDesc('offset_minutes');
    }

    /**
     * Pengecualian per tanggal: jam/tempat berubah, libur, tanggal tambahan.
     */
    public function exceptions(): HasMany
    {
        return $this->hasMany(ScheduledNotificationException::class)
            ->orderBy('activity_date');
    }

    /**
     * @return array<int, array{chat_id: string, label: string}>
     */
    public function targetList(): array
    {
        $targets = $this->relationLoaded('targets')
            ? $this->targets
            : $this->targets()->get();

        return $targets
            ->filter(fn (ScheduledNotificationTarget $target) => trim((string) $target->chat_id) !== '')
            ->map(fn (ScheduledNotificationTarget $target) => [
                'chat_id' => (string) $target->chat_id,
                'label' => (string) ($target->label ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function chatIds(): array
    {
        return array_values(array_unique(array_map(
            fn (array $target) => $target['chat_id'],
            $this->targetList(),
        )));
    }

    /**
     * Simpan daftar target (ganti seluruh isi).
     *
     * @param  array<int, array{chat_id: string, label?: string|null}>  $targets
     */
    public function syncTargets(array $targets): void
    {
        $normalized = [];
        $seen = [];

        foreach ($targets as $target) {
            $chatId = trim((string) ($target['chat_id'] ?? ''));

            if ($chatId === '' || isset($seen[$chatId])) {
                continue;
            }

            $seen[$chatId] = true;
            $label = trim((string) ($target['label'] ?? ''));

            $normalized[] = [
                'chat_id' => $chatId,
                'label' => $label === '' ? null : mb_substr($label, 0, 120),
            ];
        }

        $this->targets()->delete();

        foreach ($normalized as $index => $target) {
            $this->targets()->create([
                'chat_id' => $target['chat_id'],
                'label' => $target['label'],
                'sort_order' => $index,
            ]);
        }
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function timeLabel(): string
    {
        return substr((string) $this->time, 0, 5);
    }

    public function endTimeLabel(): string
    {
        return $this->end_time ? substr((string) $this->end_time, 0, 5) : '';
    }

    /**
     * Rentang jam latihan: "19:30 – 21:30" atau "19:30" bila jam selesai kosong.
     */
    public function timeRangeLabel(?string $endTime = null): string
    {
        $end = $endTime !== null ? substr($endTime, 0, 5) : $this->endTimeLabel();

        return $end === '' ? $this->timeLabel() : $this->timeLabel().' – '.$end;
    }

    /**
     * Ringkasan pola untuk tabel daftar, mis. "Rab, Kam · 19:30".
     */
    public function scheduleSummary(): string
    {
        $days = $this->daysLabel();

        return ($days === '-' ? 'Tanggal khusus' : $days).' · '.$this->timeRangeLabel();
    }

    public function daysLabel(): string
    {
        $names = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

        $days = array_values(array_filter(array_map(
            fn ($day) => $names[(int) $day] ?? null,
            (array) $this->days_of_week,
        )));

        return $days === [] ? '-' : implode(', ', $days);
    }

    /**
     * Label pengingat untuk tabel daftar, mis. "H-7, H-1, H-6 jam".
     */
    public function remindersLabel(): string
    {
        $reminders = $this->relationLoaded('reminders')
            ? $this->reminders
            : $this->reminders()->get();

        if ($reminders->isEmpty()) {
            return '-';
        }

        return $reminders->map(fn (ScheduledNotificationReminder $reminder) => $reminder->label())->implode(', ');
    }

    /**
     * Kode otomatis dari nama: 5 karakter alfanumerik pertama.
     * Kode dipakai pada perintah `/cancel-schedule` dan tidak berubah saat edit.
     */
    public static function generateCode(string $name): string
    {
        $base = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $name));
        $base = substr($base, 0, 5);

        if (strlen($base) < 4) {
            $base = str_pad($base, 4, 'X');
        }

        $candidate = $base;
        $suffix = 2;

        while (self::codeExists($candidate)) {
            $suffixText = (string) $suffix;
            $candidate = substr($base, 0, 10 - strlen($suffixText)).$suffixText;
            $suffix++;
        }

        return $candidate;
    }

    private static function codeExists(string $code): bool
    {
        return self::withTrashed()->where('code', $code)->exists();
    }
}
