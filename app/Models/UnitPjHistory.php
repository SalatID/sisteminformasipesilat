<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Riwayat penanggung jawab (PJ) unit per periode.
 *
 * Rencana: `docs/rencana-implementasi-persentase-kehadiran-pj.md` Rev 4.
 *
 * Satu baris = satu episode: `pj_id` bertugas di `unit_id` mulai `effective_from`
 * s.d. `effective_to` (null = masih aktif). Episode paling awal dianggap berlaku
 * mundur ke belakang (untuk tanggal sebelum `effective_from` pertama).
 */
class UnitPjHistory extends Model
{
    use HasUuids;

    public const SOURCE_INITIAL = 'initial';

    public const SOURCE_BACKFILL = 'backfill_kontribusi';

    public const SOURCE_UPDATE = 'update_unit';

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'unit_id',
        'pj_id',
        'effective_from',
        'effective_to',
        'source',
        'created_by',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function pj()
    {
        return $this->belongsTo(Coach::class, 'pj_id');
    }

    /**
     * Episode per unit (urut effective_from naik).
     *
     * @param  array<int, string>  $unitIds
     * @return array<string, Collection<int, UnitPjHistory>>
     */
    public static function episodesByUnit(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $grouped = [];

        $rows = static::query()
            ->whereIn('unit_id', $unitIds)
            ->orderBy('unit_id')
            ->orderBy('effective_from')
            ->orderBy('created_at')
            ->get();

        foreach ($rows as $row) {
            $grouped[$row->unit_id][] = $row;
        }

        return array_map(fn (array $items) => collect($items), $grouped);
    }

    /**
     * PJ yang bertugas di unit pada tanggal tertentu.
     *
     * @param  Collection<int, UnitPjHistory>  $episodes
     */
    public static function pjIdAt(Collection $episodes, Carbon|string $date): ?string
    {
        if ($episodes->isEmpty()) {
            return null;
        }

        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        $sorted = $episodes->sortBy(fn (UnitPjHistory $e) => $e->effective_from->toDateString())->values();

        $match = null;
        foreach ($sorted as $episode) {
            $from = $episode->effective_from->toDateString();
            $to = $episode->effective_to?->toDateString();

            if ($from <= $day && ($to === null || $to >= $day)) {
                $match = $episode;
            }
        }

        if ($match !== null) {
            return $match->pj_id;
        }

        // Tanggal sebelum episode pertama: episode paling awal dianggap berlaku mundur.
        $first = $sorted->first();
        if ($first && $day < $first->effective_from->toDateString()) {
            return $first->pj_id;
        }

        return $sorted->last()?->pj_id;
    }

    /**
     * Episode yang beririsan dengan rentang laporan (termasuk fallback mundur
     * untuk rentang sebelum episode pertama).
     *
     * @param  Collection<int, UnitPjHistory>  $episodes
     * @return Collection<int, UnitPjHistory>
     */
    public static function episodesForRange(Collection $episodes, Carbon $rangeStart, Carbon $rangeEnd): Collection
    {
        if ($episodes->isEmpty()) {
            return collect();
        }

        $sorted = $episodes->sortBy(fn (UnitPjHistory $e) => $e->effective_from->toDateString())->values();

        $start = $rangeStart->toDateString();
        $end = $rangeEnd->toDateString();

        $overlapping = $sorted->filter(function (UnitPjHistory $episode) use ($start, $end) {
            $from = $episode->effective_from->toDateString();
            $to = $episode->effective_to?->toDateString();

            return $from <= $end && ($to === null || $to >= $start);
        })->values();

        if ($overlapping->isNotEmpty()) {
            return $overlapping;
        }

        // Rentang seluruhnya sebelum episode pertama → pakai episode pertama.
        $first = $sorted->first();
        if ($first && $end < $first->effective_from->toDateString()) {
            return collect([$first]);
        }

        return collect([$sorted->last()]);
    }

    /**
     * Catat pergantian PJ efektif pada `$effectiveDate` (default hari ini):
     * episode aktif ditutup sehari sebelum tanggal efektif, episode baru dibuka.
     * Bila episode aktif dimulai pada/ setelang setelah tanggal efektif, episode itu
     * dipakai ulang (pj_id diperbarui) agar tidak ada rentang kosong.
     */
    public static function recordChange(
        string $unitId,
        string $newPjId,
        ?Carbon $effectiveDate = null,
        ?string $userId = null,
    ): void {
        $date = ($effectiveDate ?? Carbon::now())->copy()->startOfDay();
        $day = $date->toDateString();
        $previousDay = $date->copy()->subDay()->toDateString();

        $activeEpisodes = static::query()
            ->where('unit_id', $unitId)
            ->whereNull('effective_to')
            ->orderBy('effective_from')
            ->get();

        $reused = false;

        foreach ($activeEpisodes as $episode) {
            if ($episode->effective_from->toDateString() >= $day) {
                // Episode dimulai pada hari yang sama/ setelahnya → perbarui PJ-nya.
                $episode->update([
                    'pj_id' => $newPjId,
                    'source' => self::SOURCE_UPDATE,
                    'created_by' => $userId ?? $episode->created_by,
                ]);
                $reused = true;

                continue;
            }

            if ($episode->effective_from->toDateString() > $previousDay) {
                // Episode satu hari tepat sebelum tanggal efektif → tidak bisa ditutup valid.
                $episode->delete();

                continue;
            }

            $episode->update(['effective_to' => $previousDay]);
        }

        if (! $reused) {
            static::create([
                'unit_id' => $unitId,
                'pj_id' => $newPjId,
                'effective_from' => $day,
                'effective_to' => null,
                'source' => self::SOURCE_UPDATE,
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * Buat episode awal bila unit belum punya riwayat sama sekali.
     */
    public static function recordInitial(
        string $unitId,
        string $pjId,
        ?Carbon $effectiveFrom = null,
        ?string $userId = null,
        string $source = self::SOURCE_INITIAL,
    ): void {
        $exists = static::query()->where('unit_id', $unitId)->exists();

        if ($exists) {
            return;
        }

        static::create([
            'unit_id' => $unitId,
            'pj_id' => $pjId,
            'effective_from' => ($effectiveFrom ?? Carbon::now())->toDateString(),
            'effective_to' => null,
            'source' => $source,
            'created_by' => $userId,
        ]);
    }
}
