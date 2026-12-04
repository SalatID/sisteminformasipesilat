<?php

namespace Tests\Feature;

use App\Models\Coach;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesTsVariantDatabase;
use Tests\TestCase;

/**
 * Fase 3: penentuan varian saat coach dibuat/diubah.
 *
 * Aturan yang dijaga: varian wajib diisi dan harus milik jenjang yang dipilih,
 * sehingga tidak mungkin ada coach "SM dengan tarif ST A".
 */
class CoachVariantAssignmentTest extends TestCase
{
    use UsesTsVariantDatabase;

    private string $stA;
    private string $stB;
    private string $suDef;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareTsVariantDatabase();

        $this->stA = DB::table('ts_variants')->where('ts_id', '00000000-0000-4000-8000-000000000004')->where('code', 'A')->value('id');
        $this->stB = DB::table('ts_variants')->where('ts_id', '00000000-0000-4000-8000-000000000004')->where('code', 'B')->value('id');
        $this->suDef = DB::table('ts_variants')->where('ts_id', '00000000-0000-4000-8000-000000000006')->value('id');

        $this->actingAs(User::create([
            'fullname' => 'Admin Uji',
            'email' => 'admin@uji.test',
            'password' => bcrypt('rahasia'),
        ]));
    }

    public function test_coach_st_tanpa_level_ditolak(): void
    {
        $before = Coach::count();

        $response = $this->from('/coach/create')->post(route('coach.store'), [
            'name' => 'Udin',
            'ts_id' => '00000000-0000-4000-8000-000000000004',
        ]);

        $response->assertSessionHasErrors('ts_variant_id');
        $this->assertSame($before, Coach::count());
    }

    public function test_varian_jenjang_lain_ditolak(): void
    {
        $before = Coach::count();

        $response = $this->from('/coach/create')->post(route('coach.store'), [
            'name' => 'Udin',
            'ts_id' => '00000000-0000-4000-8000-000000000004',
            'ts_variant_id' => $this->suDef,
        ]);

        $response->assertSessionHasErrors('ts_variant_id');
        $this->assertSame($before, Coach::count());
    }

    public function test_coach_st_b_tersimpan_dengan_multiplier_setengah(): void
    {
        $response = $this->post(route('coach.store'), [
            'name' => 'Bambang',
            'ts_id' => '00000000-0000-4000-8000-000000000004',
            'ts_variant_id' => $this->stB,
        ]);

        $response->assertRedirect(route('coach.index'));

        $coach = Coach::with('tsVariant', 'ts')->where('name', 'Bambang')->first();

        $this->assertNotNull($coach);
        $this->assertSame($this->stB, $coach->ts_variant_id);
        $this->assertSame('ST', $coach->ts->alias);
        $this->assertEqualsWithDelta(0.50, $coach->contributionMultiplier(), 0.0001);
    }

    public function test_coach_st_a_tersimpan_dengan_multiplier_penuh(): void
    {
        $this->post(route('coach.store'), [
            'name' => 'Udin',
            'ts_id' => '00000000-0000-4000-8000-000000000004',
            'ts_variant_id' => $this->stA,
        ])->assertRedirect(route('coach.index'));

        $coach = Coach::with('tsVariant')->where('name', 'Udin')->first();

        $this->assertEqualsWithDelta(1.00, $coach->contributionMultiplier(), 0.0001);
    }

    public function test_ubah_jenjang_ke_su_wajib_memakai_varian_su(): void
    {
        $coach = Coach::find('10000000-0000-4000-8000-000000000001');

        // Varian ST tidak sah untuk jenjang SU.
        $this->from('/coach/'.$coach->id.'/edit')
            ->put(route('coach.update', $coach->id), [
                'name' => $coach->name,
                'ts_id' => '00000000-0000-4000-8000-000000000006',
                'ts_variant_id' => $this->stA,
            ])
            ->assertSessionHasErrors('ts_variant_id');

        $this->assertSame('00000000-0000-4000-8000-000000000004', $coach->fresh()->ts_id);

        // Varian SU diterima dan multiplier ikut berubah.
        $this->put(route('coach.update', $coach->id), [
            'name' => $coach->name,
            'ts_id' => '00000000-0000-4000-8000-000000000006',
            'ts_variant_id' => $this->suDef,
        ])->assertRedirect(route('coach.index'));

        $updated = Coach::with('tsVariant')->find($coach->id);

        $this->assertSame('00000000-0000-4000-8000-000000000006', $updated->ts_id);
        $this->assertEqualsWithDelta(3.00, $updated->contributionMultiplier(), 0.0001);
    }
}