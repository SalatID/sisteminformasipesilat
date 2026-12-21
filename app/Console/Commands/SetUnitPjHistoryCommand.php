<?php

namespace App\Console\Commands;

use App\Models\Coach;
use App\Models\Unit;
use App\Models\UnitPjHistory;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Tetapkan riwayat PJ unit secara manual (koreksi data).
 *
 * Dipakai bila riwayat hasil backfill kontribusi keliru (mis. kontribusi
 * gantungan yang `is_pj`-nya mengikuti PJ saat input, bukan PJ pada periode
 * tsb). Seluruh riwayat unit diganti dengan daftar episode yang diberikan;
 * episode bertanda `source = manual` dan tidak disentuh `pj-history:backfill`.
 */
class SetUnitPjHistoryCommand extends Command
{
    protected $signature = 'pj-history:set
        {unit : UUID atau nama unit}
        {episodes* : Episode format YYYY-MM-DD=PJ (UUID atau nama coach), urut naik; episode berlaku sampai sehari sebelum episode berikutnya}';

    protected $description = 'Ganti riwayat PJ satu unit secara manual (koreksi riwayat hasil backfill)';

    public function handle(): int
    {
        if (! DB::getSchemaBuilder()->hasTable('unit_pj_histories')) {
            $this->error('Tabel unit_pj_histories belum ada. Jalankan php artisan migrate dulu.');

            return self::FAILURE;
        }

        $unit = $this->resolveUnit((string) $this->argument('unit'));

        if ($unit === null) {
            $this->error('Unit tidak ditemukan (atau namanya lebih dari satu — pakai UUID).');

            return self::FAILURE;
        }

        $parsed = [];
        foreach ((array) $this->argument('episodes') as $raw) {
            $episode = $this->parseEpisode((string) $raw);

            if ($episode === null) {
                return self::FAILURE;
            }

            if ($parsed !== [] && $episode['from'] <= end($parsed)['from']) {
                $this->error('Tanggal episode harus urut naik dan unik: ' . $raw);

                return self::FAILURE;
            }

            $parsed[] = $episode;
        }

        DB::transaction(function () use ($unit, $parsed) {
            DB::table('unit_pj_histories')->where('unit_id', $unit->id)->delete();

            foreach ($parsed as $index => $episode) {
                $next = $parsed[$index + 1] ?? null;
                $effectiveTo = $next !== null
                    ? Carbon::createFromFormat('Y-m-d', $next['from'])->subDay()->toDateString()
                    : null;

                UnitPjHistory::create([
                    'unit_id' => $unit->id,
                    'pj_id' => $episode['pj_id'],
                    'effective_from' => $episode['from'],
                    'effective_to' => $effectiveTo,
                    'source' => UnitPjHistory::SOURCE_MANUAL,
                    'created_by' => null,
                ]);
            }

            $latestPjId = end($parsed)['pj_id'];
            DB::table('units')->where('id', $unit->id)->update([
                'pj_id' => $latestPjId,
                'updated_at' => now(),
            ]);
        });

        $this->info("Riwayat PJ unit {$unit->name} diganti (" . count($parsed) . ' episode, source=manual):');

        foreach ($parsed as $index => $episode) {
            $next = $parsed[$index + 1] ?? null;
            $to = $next !== null
                ? Carbon::createFromFormat('Y-m-d', $next['from'])->subDay()->toDateString()
                : 'seterusnya';
            $name = DB::table('coachs')->where('id', $episode['pj_id'])->value('name');

            $this->line("  {$episode['from']} s.d. {$to} | {$name}");
        }

        return self::SUCCESS;
    }

    private function resolveUnit(string $value): ?object
    {
        $byId = DB::table('units')->whereNull('deleted_at')->where('id', $value)->first();

        if ($byId !== null) {
            return $byId;
        }

        $matches = DB::table('units')->whereNull('deleted_at')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($value))])
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * @return array{from: string, pj_id: string}|null
     */
    private function parseEpisode(string $raw): ?array
    {
        $parts = explode('=', $raw, 2);

        if (count($parts) !== 2) {
            $this->error("Format episode harus YYYY-MM-DD=PJ, contoh 2026-06-01=Ummul Ubaedillah: {$raw}");

            return null;
        }

        [$datePart, $pjPart] = [trim($parts[0]), trim($parts[1])];

        try {
            $date = Carbon::createFromFormat('Y-m-d', $datePart);
        } catch (\Throwable) {
            $date = false;
        }

        if ($date === false || $date->format('Y-m-d') !== $datePart) {
            $this->error("Tanggal tidak valid (pakai YYYY-MM-DD): {$datePart}");

            return null;
        }

        $byId = Coach::query()->whereNull('deleted_at')->where('id', $pjPart)->first();

        if ($byId !== null) {
            return ['from' => $datePart, 'pj_id' => $byId->id];
        }

        $matches = Coach::query()->whereNull('deleted_at')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($pjPart)])
            ->get();

        if ($matches->count() !== 1) {
            $this->error("PJ tidak ditemukan / lebih dari satu (pakai UUID): {$pjPart}");

            return null;
        }

        return ['from' => $datePart, 'pj_id' => $matches->first()->id];
    }
}
