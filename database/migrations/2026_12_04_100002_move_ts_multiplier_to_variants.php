<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pindahkan tarif dari `ts.multiplier` ke `ts_variants`, lalu isi varian
 * setiap coach.
 *
 * Aturan:
 *  - jenjang selain ST mendapat satu varian `DEF` dengan nilai persis seperti
 *    `ts.multiplier` saat ini;
 *  - ST mendapat dua varian: `A` (memakai nilai lama, 1.00) dan `B` (0.50);
 *  - seluruh coach yang jenjangnya ST menjadi A, sisanya DEF.
 *
 * Idempoten: varian memakai `updateOrInsert` pada (ts_id, code), backfill
 * coach berbasis `ts_id` sehingga aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $jenjang = DB::table('ts')->orderBy('ts_seq')->get();

        foreach ($jenjang as $ts) {
            if (strtoupper((string) $ts->alias) === 'ST') {
                $this->upsertVariant($ts->id, 'A', 'ST A', (float) $ts->multiplier, $now);
                $this->upsertVariant($ts->id, 'B', 'ST B', 0.50, $now);
                continue;
            }

            $this->upsertVariant($ts->id, 'DEF', null, (float) $ts->multiplier, $now);
        }

        // Backfill varian coach: ST -> A, jenjang lain -> DEF milik jenjangnya.
        $coaches = DB::table('coachs')->select('id', 'ts_id')->get();

        foreach ($coaches as $coach) {
            $ts = $jenjang->firstWhere('id', $coach->ts_id);

            if ($ts === null) {
                continue;
            }

            $code = strtoupper((string) $ts->alias) === 'ST' ? 'A' : 'DEF';

            $variantId = DB::table('ts_variants')
                ->where('ts_id', $ts->id)
                ->where('code', $code)
                ->value('id');

            if ($variantId !== null) {
                DB::table('coachs')->where('id', $coach->id)->update(['ts_variant_id' => $variantId]);
            }
        }

        Schema::table('coachs', function (Blueprint $table) {
            $table->uuid('ts_variant_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('coachs', function (Blueprint $table) {
            $table->uuid('ts_variant_id')->nullable()->change();
        });

        DB::table('coachs')->update(['ts_variant_id' => null]);
        DB::table('ts_variants')->delete();
    }

    private function upsertVariant(string $tsId, string $code, ?string $label, float $multiplier, $now): void
    {
        $existing = DB::table('ts_variants')->where('ts_id', $tsId)->where('code', $code)->first();

        if ($existing !== null) {
            DB::table('ts_variants')->where('id', $existing->id)->update([
                'label' => $label,
                'multiplier' => $multiplier,
                'updated_at' => $now,
            ]);

            return;
        }

        DB::table('ts_variants')->insert([
            'id' => (string) Str::uuid(),
            'ts_id' => $tsId,
            'code' => $code,
            'label' => $label,
            'multiplier' => $multiplier,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};