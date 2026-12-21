<?php

namespace App\Console\Commands;

use App\Models\UnitPjHistory;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Backfill riwayat PJ unit (`unit_pj_histories`) dari riwayat kontribusi.
 *
 * Rencana: `docs/rencana-implementasi-persentase-kehadiran-pj.md` Rev 4.
 *
 * Aturan:
 *  - Sumber utama: `contribution_details.is_pj = 1` per (unit, periode) dari
 *    kontribusi yang tidak di-soft-delete. Periode berbeda PJ → episode baru
 *    mulai tanggal 1 periode tsb; bulan tanpa kontribusi dianggap PJ tetap.
 *  - Bila `units.pj_id` sekarang berbeda dari PJ episode terakhir → episode
 *    baru mulai `date(units.updated_at)` (diasumsikan tanggal ganti PJ).
 *  - Unit tanpa kontribusi → satu episode `initial` mulai `date(units.created_at)`.
 *
 * Idempotent: tanpa `--force` hanya memproses unit yang belum punya riwayat;
 * `--force` menghapus seluruh isi tabel lalu menyusun ulang.
 */
class BackfillUnitPjHistoryCommand extends Command
{
    protected $signature = 'pj-history:backfill {--force : Hapus semua riwayat yang ada lalu susun ulang}';

    protected $description = 'Isi riwayat PJ unit (unit_pj_histories) dari riwayat kontribusi dan pj_id unit saat ini';

    public function handle(): int
    {
        if (! DB::getSchemaBuilder()->hasTable('unit_pj_histories')) {
            $this->error('Tabel unit_pj_histories belum ada. Jalankan php artisan migrate dulu.');

            return self::FAILURE;
        }

        $manualUnitIds = DB::table('unit_pj_histories')
            ->where('source', UnitPjHistory::SOURCE_MANUAL)
            ->distinct()
            ->pluck('unit_id')
            ->all();

        if ($this->option('force')) {
            DB::table('unit_pj_histories')
                ->whereNotIn('unit_id', $manualUnitIds)
                ->delete();
            $this->warn('Riwayat lama dihapus (--force), kecuali unit dengan episode manual.');
        }

        $units = DB::table('units')->whereNull('deleted_at')->orderBy('name')->get();
        $existingUnitIds = DB::table('unit_pj_histories')->distinct()->pluck('unit_id')->all();

        $processed = 0;
        $inserted = 0;
        $changed = [];
        $skippedManual = [];

        foreach ($units as $unit) {
            if (in_array($unit->id, $manualUnitIds, true)) {
                $skippedManual[] = $unit->name;

                continue;
            }

            if (in_array($unit->id, $existingUnitIds, true)) {
                continue;
            }

            $episodes = $this->buildEpisodes($unit);

            foreach ($episodes as $episode) {
                UnitPjHistory::create([
                    'unit_id' => $unit->id,
                    'pj_id' => $episode['pj_id'],
                    'effective_from' => $episode['effective_from'],
                    'effective_to' => $episode['effective_to'],
                    'source' => $episode['source'],
                    'created_by' => null,
                ]);
                $inserted++;
            }

            $processed++;

            if (count($episodes) > 1) {
                $changed[] = $unit->name . ' (' . count($episodes) . ' episode)';
            }
        }

        $this->info("Unit diproses: {$processed}, episode dibuat: {$inserted}");

        if ($skippedManual !== []) {
            $this->line('Dilewati karena punya episode manual: ' . implode(', ', $skippedManual));
        }

        if ($changed !== []) {
            $this->line('Unit dengan lebih dari satu episode: ' . implode(', ', $changed));
        } else {
            $this->line('Tidak ada pergantian PJ yang terdeteksi dari data yang ada.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{pj_id: string, effective_from: string, effective_to: ?string, source: string}>
     */
    private function buildEpisodes(object $unit): array
    {
        $periods = $this->contributionPeriods($unit->id);

        if ($periods === []) {
            return [[
                'pj_id' => $unit->pj_id,
                'effective_from' => Carbon::parse($unit->created_at ?? now())->toDateString(),
                'effective_to' => null,
                'source' => UnitPjHistory::SOURCE_INITIAL,
            ]];
        }

        $episodes = [];
        $current = null;

        foreach ($periods as $periode => $pjId) {
            $periodStart = Carbon::createFromFormat('Y-m-d', $periode . '-01')->startOfDay();

            if ($current === null) {
                $current = [
                    'pj_id' => $pjId,
                    'effective_from' => $periodStart->toDateString(),
                    'effective_to' => null,
                    'source' => UnitPjHistory::SOURCE_BACKFILL,
                ];

                continue;
            }

            if ($current['pj_id'] === $pjId) {
                continue;
            }

            // PJ berbeda mulai periode ini → tutup episode lama sehari sebelumnya.
            $current['effective_to'] = $periodStart->copy()->subDay()->toDateString();
            $episodes[] = $current;

            $current = [
                'pj_id' => $pjId,
                'effective_from' => $periodStart->toDateString(),
                'effective_to' => null,
                'source' => UnitPjHistory::SOURCE_BACKFILL,
            ];
        }

        if ($current['pj_id'] === $unit->pj_id || $unit->pj_id === null) {
            $episodes[] = $current;

            return $episodes;
        }

        // pj_id unit sekarang berbeda dari episode terakhir → episode baru sejak updated_at.
        $changeDate = Carbon::parse($unit->updated_at ?? now())->startOfDay();
        $currentStart = Carbon::parse($current['effective_from'])->startOfDay();

        if ($changeDate->lte($currentStart)) {
            $changeDate = $currentStart->copy()->addDay();
        }

        $current['effective_to'] = $changeDate->copy()->subDay()->toDateString();
        $episodes[] = $current;

        $episodes[] = [
            'pj_id' => $unit->pj_id,
            'effective_from' => $changeDate->toDateString(),
            'effective_to' => null,
            'source' => UnitPjHistory::SOURCE_UPDATE,
        ];

        return $episodes;
    }

    /**
     * @return array<string, string> [periode 'Y-m' => pj_id]
     */
    private function contributionPeriods(string $unitId): array
    {
        $rows = DB::select(
            "SELECT c.periode, cd.coach_id AS pj_id
             FROM contributions c
             JOIN contribution_details cd
               ON cd.contribution_id = c.id
              AND cd.deleted_at IS NULL
              AND cd.is_pj = 1
             WHERE c.deleted_at IS NULL
               AND c.unit_id = ?
             ORDER BY c.periode ASC, cd.created_at ASC",
            [$unitId],
        );

        $periods = [];
        foreach ($rows as $row) {
            if (! isset($periods[$row->periode])) {
                $periods[$row->periode] = $row->pj_id;
            }
        }

        return $periods;
    }
}
