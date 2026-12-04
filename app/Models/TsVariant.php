<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tarif per jenjang tingkatan sabuk.
 *
 * Satu jenjang bisa punya lebih dari satu varian tarif (saat ini hanya ST:
 * `A` = 1.00 dan `B` = 0.50). Jenjang lain memakai satu varian `DEF`.
 * Varian hanya memengaruhi perhitungan kontribusi; tingkatan sabuk yang
 * tampil di laporan tetap `ts.name` / `ts.alias`.
 */
class TsVariant extends Model
{
    use HasUuids;

    public const CODE_DEFAULT = 'DEF';

    protected $fillable = [
        'ts_id',
        'code',
        'label',
        'multiplier',
    ];

    protected $casts = [
        'multiplier' => 'decimal:2',
    ];

    public function ts(): BelongsTo
    {
        return $this->belongsTo(Ts::class, 'ts_id');
    }

    public function coaches(): HasMany
    {
        return $this->hasMany(Coach::class, 'ts_variant_id');
    }

    /**
     * Label siap cetak: `label` bila ada, jika tidak alias jenjang.
     */
    public function displayLabel(): string
    {
        if (filled($this->label)) {
            return (string) $this->label;
        }

        return (string) ($this->ts->alias ?? $this->ts->name ?? $this->code);
    }
}
