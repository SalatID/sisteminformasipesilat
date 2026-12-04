<?php

namespace Tests\Feature;

use App\Models\Coach;
use App\Models\TsVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesTsVariantDatabase;
use Tests\TestCase;

/**
 * Fase 1 & 2: skema varian tarif, backfill coach, dan pembacaan multiplier
 * sebagai desimal (bukan integer).
 */
class TsVariantMigrationTest extends TestCase
{
    use UsesTsVariantDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareTsVariantDatabase();
    }

    public function test_tarif_dipindah_ke_ts_variants_dan_kolom_lama_hilang(): void
    {
        $this->assertSame(11, DB::table('ts_variants')->count());
        $this->assertFalse(Schema::hasColumn('ts', 'multiplier'));
        $this->assertTrue(Schema::hasColumn('coachs', 'ts_variant_id'));
    }

    public function test_jenjang_non_st_mendapat_satu_varian_default(): void
    {
        $def = DB::table('ts_variants')->where('code', TsVariant::CODE_DEFAULT)->get();

        $this->assertCount(9, $def);
        $this->assertNull($def->first()->label);

        $su = DB::table('ts_variants')->where('ts_id', '00000000-0000-4000-8000-000000000006')->first();
        $this->assertSame('DEF', $su->code);
        $this->assertEqualsWithDelta(3.00, (float) $su->multiplier, 0.0001);
    }

    public function test_st_mendapat_dua_varian_a_dan_b(): void
    {
        $st = DB::table('ts_variants')->where('ts_id', '00000000-0000-4000-8000-000000000004')->orderBy('code')->get();

        $this->assertCount(2, $st);
        $this->assertSame('A', $st[0]->code);
        $this->assertSame('ST A', $st[0]->label);
        $this->assertEqualsWithDelta(1.00, (float) $st[0]->multiplier, 0.0001);

        $this->assertSame('B', $st[1]->code);
        $this->assertSame('ST B', $st[1]->label);
        $this->assertEqualsWithDelta(0.50, (float) $st[1]->multiplier, 0.0001);
    }

    public function test_backfill_coach_st_menjadi_a_dan_jenjang_lain_default(): void
    {
        $this->assertSame(0, DB::table('coachs')->whereNull('ts_variant_id')->count());

        foreach (['10000000-0000-4000-8000-000000000001', '10000000-0000-4000-8000-000000000002'] as $id) {
            $code = DB::table('coachs')
                ->join('ts_variants', 'ts_variants.id', '=', 'coachs.ts_variant_id')
                ->where('coachs.id', $id)
                ->value('ts_variants.code');

            $this->assertSame('A', $code);
        }

        $suCode = DB::table('coachs')
            ->join('ts_variants', 'ts_variants.id', '=', 'coachs.ts_variant_id')
            ->where('coachs.id', '10000000-0000-4000-8000-000000000003')
            ->value('ts_variants.code');

        $this->assertSame('DEF', $suCode);
    }

    public function test_varian_coach_selalu_satu_jenjang_dengan_ts(): void
    {
        $mismatch = DB::table('coachs')
            ->join('ts_variants', 'ts_variants.id', '=', 'coachs.ts_variant_id')
            ->whereColumn('ts_variants.ts_id', '!=', 'coachs.ts_id')
            ->count();

        $this->assertSame(0, $mismatch);
    }

    public function test_multiplier_dibaca_sebagai_desimal_bukan_integer(): void
    {
        $a = Coach::with('tsVariant')->find('10000000-0000-4000-8000-000000000001');
        $b = $this->makeCoachStB();

        $this->assertEqualsWithDelta(1.00, $a->contributionMultiplier(), 0.0001);
        $this->assertEqualsWithDelta(0.50, $b->contributionMultiplier(), 0.0001);

        // Inti perbaikan: (int) 0.5 = 0, sementara (float) 0.5 = 0.5.
        $finalValue = 3 * $b->contributionMultiplier() + 0;
        $this->assertEqualsWithDelta(1.50, $finalValue, 0.0001);
        $this->assertNotSame(0.0, $finalValue);
    }

    public function test_label_varian_mengikuti_label_atau_alias_jenjang(): void
    {
        $a = TsVariant::with('ts')->where('ts_id', '00000000-0000-4000-8000-000000000004')->where('code', 'A')->first();
        $su = TsVariant::with('ts')->where('ts_id', '00000000-0000-4000-8000-000000000006')->first();

        $this->assertSame('ST A', $a->displayLabel());
        $this->assertSame('SU', $su->displayLabel());
    }

    private function makeCoachStB(): Coach
    {
        $bVariantId = DB::table('ts_variants')->where('ts_id', '00000000-0000-4000-8000-000000000004')->where('code', 'B')->value('id');

        return Coach::create([
            'name' => 'Bambang ST B',
            'ts_id' => '00000000-0000-4000-8000-000000000004',
            'ts_variant_id' => $bVariantId,
        ])->load('tsVariant');
    }
}