<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceDetail;
use App\Models\Coach;
use App\Models\Unit;
use App\Models\UnitPjHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\UsesPjAttendanceReportDatabase;
use Tests\TestCase;

/**
 * Laporan persentase kehadiran PJ per unit per bulan (format pivot bulanan).
 *
 * Rencana: `docs/rencana-implementasi-persentase-kehadiran-pj.md` §10.
 * Yang dijaga test ini: perhitungan pivot (Di Unit / Di Luar Unit per bulan,
 * denominator hanya sesi `training`, PJ hadir dari `attendance_details`),
 * baris libur tidak dihitung dan diberitahukan, total 0 → "-", total periode +
 * kartu persentase, export Markdown, otorisasi 403, scoping role `pj-unit`,
 * dan validasi periode.
 */
class PjAttendancePercentageReportTest extends TestCase
{
    use UsesPjAttendanceReportDatabase;

    private User $admin;

    private Coach $pjCoach;

    private Coach $otherCoach;

    private Unit $unitA;

    private Unit $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparePjAttendanceReportDatabase();

        $this->admin = User::create([
            'fullname' => 'Admin Laporan',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super-admin',
        ]);
        $this->admin->givePermissionTo('report-pj-attendance_list');

        $this->pjCoach = Coach::create(['name' => 'PJ Satu']);
        $this->otherCoach = Coach::create(['name' => 'Pelatih Lain']);

        $this->unitA = Unit::create([
            'name' => 'Unit A',
            'training_day' => 'Tuesday',
            'pj_id' => $this->pjCoach->id,
            'is_active' => true,
        ]);

        $this->unitB = Unit::create([
            'name' => 'Unit B',
            'training_day' => 'Wednesday',
            'pj_id' => $this->otherCoach->id,
            'is_active' => false,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Unit A, November 2026: 3 latihan + 1 libur; PJ hadir di 2 latihan.
        $this->attendance($this->unitA, '2026-11-03', 'training', [$this->otherCoach]);
        $this->attendance($this->unitA, '2026-11-10', 'training', [$this->pjCoach, $this->otherCoach]);
        $this->attendance($this->unitA, '2026-11-17', 'training', [$this->pjCoach]);
        $this->attendance($this->unitA, '2026-11-24', 'cancelled', [], 'Hujan');

        // Di luar bulan yang diuji: tidak boleh ikut terhitung.
        $this->attendance($this->unitA, '2026-12-01', 'training', [$this->pjCoach]);
    }

    /**
     * @param  array<int, Coach>  $coaches
     */
    private function attendance(Unit $unit, string $date, string $status, array $coaches, ?string $reason = null): Attendance
    {
        $attendance = Attendance::create([
            'unit_id' => $unit->id,
            'attendance_status' => $status,
            'attendance_date' => $date,
            'reason' => $reason,
            'report_maker_id' => $this->otherCoach->id,
            'created_by' => $this->otherCoach->id,
        ]);

        foreach ($coaches as $coach) {
            AttendanceDetail::create([
                'attendance_id' => $attendance->id,
                'coach_id' => $coach->id,
            ]);
        }

        return $attendance;
    }

    public function test_admin_melihat_ringkasan_pivot_per_unit_bulan(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $response->assertOk();

        $units = collect($response->viewData('units'));
        $this->assertCount(2, $units, 'Satu baris per unit (bukan per unit-bulan).');
        $this->assertSame(['2026-11'], $response->viewData('months'));

        $unitA = $units->firstWhere('unit_id', $this->unitA->id);
        $this->assertSame('Unit A', $unitA['unit_name']);
        $this->assertSame('PJ Satu', $unitA['pj_name']);
        $this->assertTrue($unitA['unit_active']);

        $novA = $unitA['months']['2026-11'];
        $this->assertSame(3, $novA['total_latihan']);
        $this->assertSame(2, $novA['hadir_pj']);
        $this->assertSame(0, $novA['hadir_pj_luar']);
        $this->assertSame(1, $novA['total_libur']);
        $this->assertSame(67, $novA['persentase']);

        $this->assertSame(2, $unitA['totals']['hadir_pj']);
        $this->assertSame(0, $unitA['totals']['hadir_pj_luar']);
        $this->assertSame(67, $unitA['totals']['kehadiran_pct']);
        $this->assertSame(0, $unitA['totals']['porsi_luar_pct']);

        // otherCoach (PJ Unit B) hadir di 2 latihan Unit A → di luar unitnya.
        $unitB = $units->firstWhere('unit_id', $this->unitB->id);
        $this->assertFalse($unitB['unit_active']);
        $novB = $unitB['months']['2026-11'];
        $this->assertSame(0, $novB['total_latihan']);
        $this->assertSame(0, $novB['hadir_pj']);
        $this->assertSame(2, $novB['hadir_pj_luar']);
        $this->assertNull($novB['persentase'], 'Tanpa latihan, persentase harus kosong (bukan 0%).');
        $this->assertNull($unitB['totals']['kehadiran_pct']);
        $this->assertSame(100, $unitB['totals']['porsi_luar_pct']);

        $response->assertSee('67%');
        $response->assertSee('>2</strong>/3', false);
        // Kolom total menampilkan kehadiran/total latihan + card persentase.
        $response->assertSee('<div class="pj-frac pj-totalfrac"><strong>2</strong>/3</div>', false);
        $response->assertSee('<div class="pj-frac pj-totalfrac pj-frac-alt"><strong>0</strong>/2</div>', false);
        $response->assertSee('<div class="pj-frac pj-totalfrac pj-frac-alt"><strong>2</strong>/2</div>', false);
        $response->assertSee('<div class="pj-frac pj-totalfrac pj-frac-dim">&ndash;</div>', false);
        $response->assertSee('pj-liburcard', false);
        $response->assertSee('libur 1 kali');
        $response->assertSee('Nonaktif');
        $response->assertSee('November 2026');
        $response->assertSee('Total<br>di Unit', false);
        $response->assertSee('Total<br>di Luar Unit', false);
    }

    public function test_detail_unit_menampilkan_sesi_latihan_dan_baris_libur(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitA->id,
            'month' => '2026-11',
        ]));

        $response->assertOk();
        $response->assertViewIs('pages.admin.attendance.report.partials.pj-attendance-detail');

        $this->assertSame(3, $response->viewData('totalLatihan'));
        $this->assertSame(2, $response->viewData('hadirPj'));
        $this->assertSame(1, $response->viewData('totalLibur'));
        $this->assertSame(67, $response->viewData('persentase'));

        $rows = $response->viewData('rows');
        $this->assertCount(4, $rows, '3 latihan + 1 libur pada November; Desember tidak ikut.');

        $attended = $rows->first(fn ($row) => $row['date']->toDateString() === '2026-11-10');
        $this->assertTrue($attended['is_training']);
        $this->assertTrue($attended['pj_hadir']);
        $this->assertTrue($attended['coaches']->contains(fn ($coach) => $coach['name'] === 'PJ Satu' && $coach['is_pj']));

        $missed = $rows->first(fn ($row) => $row['date']->toDateString() === '2026-11-03');
        $this->assertTrue($missed['is_training']);
        $this->assertFalse($missed['pj_hadir']);

        $holiday = $rows->first(fn ($row) => $row['date']->toDateString() === '2026-11-24');
        $this->assertFalse($holiday['is_training']);
        $this->assertFalse($holiday['pj_hadir']);
        $this->assertSame('Diliburkan Pelatih', $holiday['status_label']);
        $this->assertSame('Hujan', $holiday['reason']);

        $response->assertSee('hari libur');
        $response->assertSee('tidak dihitung');
        $response->assertSee('Hujan');
        $response->assertSee('2 / 3 latihan');
    }

    public function test_unit_tanpa_latihan_persentase_kosong_dan_detail_kosong(): void
    {
        $index = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $unitB = collect($index->viewData('units'))->firstWhere('unit_id', $this->unitB->id);
        $this->assertNull($unitB['months']['2026-11']['persentase']);
        $this->assertNull($unitB['totals']['kehadiran_pct']);
        $index->assertSee('pj-pcard-none', false);

        $detail = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitB->id,
            'month' => '2026-11',
        ]));

        $detail->assertOk();
        $this->assertTrue($detail->viewData('rows')->isEmpty());
        $this->assertSame(0, $detail->viewData('totalLatihan'));
        $this->assertNull($detail->viewData('persentase'));
        $detail->assertSee('Belum ada data absensi');
    }

    public function test_rentang_beberapa_bulan_menjadi_kolom_pivot_dan_total_dijumlah(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-12',
        ]));

        $response->assertOk();
        $this->assertSame(['2026-11', '2026-12'], $response->viewData('months'));

        $units = collect($response->viewData('units'));
        $this->assertCount(2, $units, 'Tetap satu baris per unit; bulan menjadi kolom.');

        $unitA = $units->firstWhere('unit_id', $this->unitA->id);
        $this->assertSame(['2026-11', '2026-12'], array_keys($unitA['months']));

        $dec = $unitA['months']['2026-12'];
        $this->assertSame(1, $dec['total_latihan']);
        $this->assertSame(1, $dec['hadir_pj']);
        $this->assertSame(100, $dec['persentase']);

        // Total periode: Nov 2/3 + Des 1/1 = 3 dari 4 latihan → 75%.
        $this->assertSame(3, $unitA['totals']['hadir_pj']);
        $this->assertSame(4, $unitA['totals']['total_latihan']);
        $this->assertSame(75, $unitA['totals']['kehadiran_pct']);

        $summary = $response->viewData('summary');
        $this->assertSame(1, $summary['months']['2026-12']['hadir_pj']);
        $this->assertSame(3, $summary['hadir_pj']);
    }

    public function test_kehadiran_pj_di_luar_unit_masuk_kolom_di_luar_unit_dan_porsi_luar(): void
    {
        $thirdCoach = Coach::create(['name' => 'PJ Tiga']);
        $unitC = Unit::create([
            'name' => 'Unit C',
            'training_day' => 'Thursday',
            'pj_id' => $thirdCoach->id,
            'is_active' => true,
        ]);

        // PJ Unit A (pjCoach) mengajar di Unit C — bukan unitnya.
        $this->attendance($unitC, '2026-11-05', 'training', [$this->pjCoach]);

        $index = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $index->assertOk();
        $units = collect($index->viewData('units'))->keyBy('unit_id');

        $unitA = $units[$this->unitA->id];
        $this->assertSame(2, $unitA['months']['2026-11']['hadir_pj']);
        $this->assertSame(1, $unitA['months']['2026-11']['hadir_pj_luar'], 'pjCoach hadir 1 sesi di Unit C.');
        $this->assertSame(67, $unitA['months']['2026-11']['persentase'], 'Persentase tetap dari kehadiran di unit sendiri.');
        $this->assertSame(2, $unitA['totals']['hadir_pj']);
        $this->assertSame(1, $unitA['totals']['hadir_pj_luar']);
        $this->assertSame(33, $unitA['totals']['porsi_luar_pct'], '1 dari 3 kehadiran PJ terjadi di luar unit.');

        $unitB = $units[$this->unitB->id];
        $this->assertSame(0, $unitB['months']['2026-11']['hadir_pj']);
        $this->assertSame(2, $unitB['months']['2026-11']['hadir_pj_luar'], 'otherCoach hadir 2 sesi di Unit A.');
        $this->assertSame(100, $unitB['totals']['porsi_luar_pct']);

        $unitC = $units[$unitC->id];
        $this->assertSame(1, $unitC['months']['2026-11']['total_latihan']);
        $this->assertSame(0, $unitC['months']['2026-11']['hadir_pj']);
        $this->assertSame(0, $unitC['months']['2026-11']['hadir_pj_luar']);
        $this->assertSame(0, $unitC['totals']['hadir_pj']);
        $this->assertNull($unitC['totals']['porsi_luar_pct']);

        $summary = $index->viewData('summary');
        $this->assertSame(1 + 2 + 0, $summary['hadir_pj_luar']);
    }

    public function test_detail_menampilkan_sesi_pj_di_unit_lain_dan_info_bila_tidak_ada(): void
    {
        $thirdCoach = Coach::create(['name' => 'PJ Tiga']);
        $unitC = Unit::create([
            'name' => 'Unit C',
            'training_day' => 'Thursday',
            'pj_id' => $thirdCoach->id,
            'is_active' => true,
        ]);
        $this->attendance($unitC, '2026-11-05', 'training', [$this->pjCoach]);

        $detailA = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitA->id,
            'month' => '2026-11',
        ]));

        $detailA->assertOk();
        $this->assertSame(1, $detailA->viewData('hadirPjLuar'));
        $outside = $detailA->viewData('outsideRows');
        $this->assertCount(1, $outside);
        $this->assertSame('Unit C', $outside[0]['unit_name']);
        $this->assertSame('2026-11-05', $outside[0]['date']->toDateString());
        $this->assertTrue($outside[0]['coaches']->contains(fn ($coach) => $coach['name'] === 'PJ Satu' && $coach['is_pj']));

        $detailA->assertSee('Kehadiran PJ di Luar Unit');
        $detailA->assertSee('Unit C');
        $this->assertSame(67, $detailA->viewData('persentase'), 'Persentase modal tetap memakai kehadiran di unit sendiri.');

        $detailC = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $unitC->id,
            'month' => '2026-11',
        ]));

        $detailC->assertOk();
        $this->assertTrue($detailC->viewData('outsideRows')->isEmpty());
        $detailC->assertSee('tidak tercatat hadir di luar unitnya');
    }

    public function test_pj_multi_unit_kehadiran_di_unit_yang_juga_dipimpin_tidak_dihitung_luar_dan_footer_unik(): void
    {
        // pjCoach memimpin Unit A dan Unit C; otherCoach memimpin Unit B.
        $unitC = Unit::create([
            'name' => 'Unit C',
            'training_day' => 'Thursday',
            'pj_id' => $this->pjCoach->id,
            'is_active' => true,
        ]);

        // pjCoach mengajar di Unit C (unitnya sendiri) → bukan luar.
        $this->attendance($unitC, '2026-11-04', 'training', [$this->pjCoach]);
        // pjCoach mengajar di Unit B (bukan unitnya) → luar.
        $this->attendance($this->unitB, '2026-11-05', 'training', [$this->pjCoach]);

        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $response->assertOk();
        $units = collect($response->viewData('units'))->keyBy('unit_id');

        $unitA = $units[$this->unitA->id];
        // Sesi Unit A Nov: 3, 10, 17 (semua milik pjCoach) + libur 24.
        $this->assertSame(3, $unitA['months']['2026-11']['total_latihan']);
        $this->assertSame(2, $unitA['months']['2026-11']['hadir_pj']);
        $this->assertSame(1, $unitA['months']['2026-11']['hadir_pj_luar'], 'Hanya kehadiran di Unit B yang dihitung luar.');
        $this->assertSame(1, $unitA['totals']['hadir_pj_luar']);

        $unitC = $units[$unitC->id];
        $this->assertSame(1, $unitC['months']['2026-11']['hadir_pj']);
        $this->assertSame(1, $unitC['months']['2026-11']['hadir_pj_luar'], 'Kehadiran di Unit A/C (unitnya) tidak dihitung luar.');
        $this->assertSame(50, $unitC['totals']['porsi_luar_pct']);

        $unitB = $units[$this->unitB->id];
        $this->assertSame(1, $unitB['months']['2026-11']['total_latihan']);
        $this->assertSame(0, $unitB['months']['2026-11']['hadir_pj']);
        $this->assertSame(2, $unitB['months']['2026-11']['hadir_pj_luar'], 'otherCoach hadir di Unit A (3 & 10 Nov).');

        // Footer: luar unik per PJ (pjCoach 1 + otherCoach 2 = 3), bukan jumlah baris (1+2+1 = 4).
        $summary = $response->viewData('summary');
        $this->assertSame(3, $summary['months']['2026-11']['hadir_pj_luar']);
        $this->assertSame(3, $summary['hadir_pj_luar']);
        $this->assertSame(3, $summary['hadir_pj'], 'hadir dihitung per baris episode (2+0+1).');
    }

    public function test_kalideres_tidak_ditampilkan_dan_tidak_dihitung(): void
    {
        $kalideresId = \App\Http\Controllers\PjAttendanceReportController::EXCLUDED_UNIT_IDS[0];

        DB::table('units')->insert([
            'id' => $kalideresId,
            'name' => 'KALIDERES',
            'training_day' => 'Sunday',
            'pj_id' => $this->pjCoach->id,
            'is_active' => 1,
            'created_at' => '2026-01-09 10:00:00',
            'updated_at' => '2026-01-09 10:00:00',
        ]);

        // Latihan gabungan di KALIDERES dihadiri pjCoach & otherCoach — tidak boleh dihitung.
        $this->attendance(Unit::find($kalideresId), '2026-11-06', 'training', [$this->pjCoach, $this->otherCoach]);

        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $response->assertOk();
        $units = collect($response->viewData('units'));

        $this->assertNull($units->firstWhere('unit_id', $kalideresId), 'Baris KALIDERES tidak ditampilkan.');
        $this->assertCount(2, $units, 'Hanya Unit A dan Unit B.');

        $unitA = $units->firstWhere('unit_id', $this->unitA->id);
        $unitB = $units->firstWhere('unit_id', $this->unitB->id);

        $this->assertSame(0, $unitA['months']['2026-11']['hadir_pj_luar'], 'Kehadiran di KALIDERES tidak dihitung luar.');
        $this->assertSame(2, $unitB['months']['2026-11']['hadir_pj_luar'], 'KALIDERES tidak menambah luar otherCoach.');

        $summary = $response->viewData('summary');
        $this->assertSame(2, $summary['hadir_pj']);
        $this->assertSame(2, $summary['hadir_pj_luar']);

        // Detail unit KALIDERES tidak dapat diakses.
        $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $kalideresId,
            'month' => '2026-11',
        ]))->assertForbidden();

        // Modal Unit B: daftar sesi luar hanya Unit A, bukan KALIDERES.
        $detailB = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitB->id,
            'month' => '2026-11',
        ]));
        $detailB->assertOk();
        $this->assertSame(2, $detailB->viewData('hadirPjLuar'));
        $this->assertCount(2, $detailB->viewData('outsideRows'));
    }

    public function test_export_markdown_berisi_tabel_pivot_dan_ringkasan(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.export-md', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/markdown', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString(
            'Presentase_Kehadiran_PJ_2026-11_2026-11.md',
            (string) $response->headers->get('Content-Disposition'),
        );

        $md = $response->getContent();

        $this->assertStringContainsString('# Presentase Kehadiran PJ per Unit', $md);
        $this->assertStringContainsString('Periode: November 2026 - November 2026', $md);
        $this->assertStringContainsString(
            '| No | Nama Unit | PJ | November 2026 - Di Unit | November 2026 - Di Luar Unit | Total di Unit | Total di Luar Unit |',
            $md,
        );
        $this->assertStringContainsString(
            '| 1 | Unit A | PJ Satu | 2/3 (libur 1 kali) | 0/3 (libur 1 kali) | 2/3 (67%) | 0/2 (0%) |',
            $md,
        );
        $this->assertStringContainsString(
            '| 2 | Unit B (Nonaktif) | Pelatih Lain | - | 2 | - | 2/2 (100%) |',
            $md,
        );
        $this->assertStringContainsString('**Total semua unit**', $md);
        $this->assertStringContainsString('## Keterangan', $md);
        $this->assertStringContainsString('hadir/total latihan', $md);
    }

    public function test_sort_berdasarkan_kolom_total_di_unit_dan_di_luar_unit(): void
    {
        $params = ['start_period' => '2026-11', 'end_period' => '2026-11'];

        $unitIds = fn ($response) => collect($response->viewData('units'))->pluck('unit_id')->all();

        // Default (tanpa sort): urut nama unit.
        $default = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params));
        $this->assertSame([$this->unitA->id, $this->unitB->id], $unitIds($default));

        // Total di Unit desc: Unit A (2) sebelum Unit B (0).
        $descUnit = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_unit',
            'direction' => 'desc',
        ]));
        $this->assertSame([$this->unitA->id, $this->unitB->id], $unitIds($descUnit));
        $this->assertSame('total_unit', $descUnit->viewData('sort'));
        $this->assertSame('desc', $descUnit->viewData('sortDirection'));

        // Total di Unit asc: Unit B (0) sebelum Unit A (2).
        $ascUnit = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_unit',
            'direction' => 'asc',
        ]));
        $this->assertSame([$this->unitB->id, $this->unitA->id], $unitIds($ascUnit));

        // Total di Luar Unit desc: Unit B (2) sebelum Unit A (0).
        $descLuar = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_luar',
            'direction' => 'desc',
        ]));
        $this->assertSame([$this->unitB->id, $this->unitA->id], $unitIds($descLuar));

        // Total di Luar Unit asc: Unit A (0) sebelum Unit B (2).
        $ascLuar = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_luar',
            'direction' => 'asc',
        ]));
        $this->assertSame([$this->unitA->id, $this->unitB->id], $unitIds($ascLuar));

        // Nilai sort tak dikenal diabaikan → kembali ke urutan nama unit.
        $invalid = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'ngawur',
        ]));
        $this->assertNull($invalid->viewData('sort'));
        $this->assertSame([$this->unitA->id, $this->unitB->id], $unitIds($invalid));

        // Export MD mengikuti sort yang aktif.
        $md = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.export-md', $params + [
            'sort' => 'total_luar',
            'direction' => 'desc',
        ]));
        $md->assertOk();
        $content = $md->getContent();
        $this->assertLessThan(strpos($content, '| 2 | Unit A |'), strpos($content, '| 1 | Unit B (Nonaktif) |'));
    }

    public function test_sort_total_di_unit_dan_di_luar_unit_bisa_berdasarkan_angka_atau_persen(): void
    {
        $thirdCoach = Coach::create(['name' => 'PJ Tiga']);

        $unitC = Unit::create(['name' => 'Unit C', 'training_day' => 'Thursday', 'pj_id' => $this->pjCoach->id, 'is_active' => true]);
        $unitD = Unit::create(['name' => 'Unit D', 'training_day' => 'Friday', 'pj_id' => $thirdCoach->id, 'is_active' => true]);
        $unitE = Unit::create(['name' => 'Unit E', 'training_day' => 'Saturday', 'pj_id' => $thirdCoach->id, 'is_active' => true]);

        // Unit C: pjCoach hadir 1/1 → 100%.
        $this->attendance($unitC, '2026-11-04', 'training', [$this->pjCoach]);
        // Unit D: thirdCoach hadir 2/4 → 50%; pjCoach ikut hadir di 2 sesi (luar baginya).
        $this->attendance($unitD, '2026-11-05', 'training', [$thirdCoach, $this->pjCoach]);
        $this->attendance($unitD, '2026-11-06', 'training', [$thirdCoach, $this->pjCoach]);
        $this->attendance($unitD, '2026-11-07', 'training', []);
        $this->attendance($unitD, '2026-11-08', 'training', []);
        // Unit B: sesi milik otherCoach dihadiri pjCoach → luar pjCoach +1; otherCoach 0/1.
        $this->attendance($this->unitB, '2026-11-09', 'training', [$this->pjCoach]);
        // Unit E: tanpa latihan → persentase null.

        $params = ['start_period' => '2026-11', 'end_period' => '2026-11'];
        $idsOf = fn ($response) => collect($response->viewData('units'))->pluck('unit_id')->all();

        // Total di Unit — angka: A/D (2) sebelum C (1) sebelum B/E (0).
        $unitAngka = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_unit', 'metric' => 'angka', 'direction' => 'desc',
        ]));
        $this->assertSame([$this->unitA->id, $unitD->id, $unitC->id, $this->unitB->id, $unitE->id], $idsOf($unitAngka));
        $this->assertSame('angka', $unitAngka->viewData('sortMetric'));

        // Total di Unit — persen desc: C (100%) sebelum A (67%) sebelum D (50%) sebelum B (0%), E (null) paling bawah.
        $unitPersenDesc = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_unit', 'metric' => 'persen', 'direction' => 'desc',
        ]));
        $this->assertSame([$unitC->id, $this->unitA->id, $unitD->id, $this->unitB->id, $unitE->id], $idsOf($unitPersenDesc));
        $this->assertSame('persen', $unitPersenDesc->viewData('sortMetric'));

        // Total di Unit — persen asc: B (0%) sebelum D (50%) sebelum A (67%) sebelum C (100%), E (null) tetap di bawah.
        $unitPersenAsc = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_unit', 'metric' => 'persen', 'direction' => 'asc',
        ]));
        $this->assertSame([$this->unitB->id, $unitD->id, $this->unitA->id, $unitC->id, $unitE->id], $idsOf($unitPersenAsc));

        // Total di Luar Unit — angka: pjCoach (3) di A/C, otherCoach (2) di B, thirdCoach (0) di D/E.
        $luarAngka = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_luar', 'metric' => 'angka', 'direction' => 'desc',
        ]));
        $this->assertSame([$this->unitA->id, $unitC->id, $this->unitB->id, $unitD->id, $unitE->id], $idsOf($luarAngka));

        // Total di Luar Unit — persen desc: B (100%) sebelum C (75%) sebelum A (60%) sebelum D (0%), E (null) paling bawah.
        $luarPersenDesc = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_luar', 'metric' => 'persen', 'direction' => 'desc',
        ]));
        $this->assertSame([$this->unitB->id, $unitC->id, $this->unitA->id, $unitD->id, $unitE->id], $idsOf($luarPersenDesc));

        // Total di Luar Unit — persen asc: D (0%) sebelum A (60%) sebelum C (75%) sebelum B (100%), E (null) tetap di bawah.
        $luarPersenAsc = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_luar', 'metric' => 'persen', 'direction' => 'asc',
        ]));
        $this->assertSame([$unitD->id, $this->unitA->id, $unitC->id, $this->unitB->id, $unitE->id], $idsOf($luarPersenAsc));

        // Metrik tak dikenal → fallback ke angka.
        $invalid = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', $params + [
            'sort' => 'total_unit', 'metric' => 'ngawur',
        ]));
        $this->assertSame('angka', $invalid->viewData('sortMetric'));
        $this->assertSame([$this->unitA->id, $unitD->id, $unitC->id, $this->unitB->id, $unitE->id], $idsOf($invalid));

        // Export MD mengikuti sort + metrik yang aktif.
        $md = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.export-md', $params + [
            'sort' => 'total_unit', 'metric' => 'persen', 'direction' => 'desc',
        ]));
        $md->assertOk();
        $content = $md->getContent();
        $this->assertLessThan(strpos($content, '| 2 | Unit A |'), strpos($content, '| 1 | Unit C |'));
    }

    public function test_pj_berganti_di_tengah_bulan_memecah_baris_dan_menghitung_per_tanggal_sesi(): void
    {
        $newPjCoach = Coach::create(['name' => 'PJ Baru']);

        UnitPjHistory::create([
            'unit_id' => $this->unitA->id,
            'pj_id' => $this->pjCoach->id,
            'effective_from' => '2026-10-01',
            'effective_to' => '2026-11-14',
            'source' => UnitPjHistory::SOURCE_INITIAL,
        ]);
        UnitPjHistory::create([
            'unit_id' => $this->unitA->id,
            'pj_id' => $newPjCoach->id,
            'effective_from' => '2026-11-15',
            'effective_to' => null,
            'source' => UnitPjHistory::SOURCE_UPDATE,
        ]);

        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $response->assertOk();

        $rows = collect($response->viewData('units'));
        $this->assertCount(3, $rows, 'Unit A dipecah dua (PJ lama & PJ baru) + Unit B.');

        $rowsA = $rows->where('unit_id', $this->unitA->id)->values();
        $this->assertCount(2, $rowsA);

        $oldRow = $rowsA->firstWhere('pj_name', 'PJ Satu');
        $newRow = $rowsA->firstWhere('pj_name', 'PJ Baru');
        $this->assertNotNull($oldRow);
        $this->assertNotNull($newRow);

        $oldNov = $oldRow['months']['2026-11'];
        $this->assertSame(2, $oldNov['total_latihan'], 'Sesi 3 & 10 Nov milik PJ lama.');
        $this->assertSame(1, $oldNov['hadir_pj']);
        $this->assertSame(0, $oldNov['total_libur']);
        $this->assertSame(50, $oldNov['persentase']);
        $this->assertSame('s.d. 14 Nov 2026', $oldRow['pj_note']);
        $this->assertSame(1, $oldRow['totals']['hadir_pj']);
        $this->assertSame(2, $oldRow['totals']['total_latihan']);
        $this->assertSame(50, $oldRow['totals']['kehadiran_pct']);

        $newNov = $newRow['months']['2026-11'];
        $this->assertSame(1, $newNov['total_latihan'], 'Sesi 17 Nov milik PJ baru.');
        $this->assertSame(0, $newNov['hadir_pj']);
        $this->assertSame(1, $newNov['total_libur'], 'Libur 24 Nov milik PJ baru.');
        $this->assertSame(0, $newNov['persentase']);
        $this->assertSame('sejak 15 Nov 2026', $newRow['pj_note']);

        // Detail per PJ: hanya sesi pada rentang tugas PJ tsb.
        $oldDetail = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitA->id,
            'month' => '2026-11',
            'pj_id' => $this->pjCoach->id,
        ]));
        $oldDetail->assertOk();
        $this->assertCount(2, $oldDetail->viewData('rows'));
        $this->assertSame(2, $oldDetail->viewData('totalLatihan'));
        $this->assertSame(1, $oldDetail->viewData('hadirPj'));
        $this->assertSame('s.d. 14 Nov 2026', $oldDetail->viewData('pjNote'));
        $oldDetail->assertSee('s.d. 14 Nov 2026');

        $newDetail = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitA->id,
            'month' => '2026-11',
            'pj_id' => $newPjCoach->id,
        ]));
        $newDetail->assertOk();
        $this->assertCount(2, $newDetail->viewData('rows'), '17 Nov + libur 24 Nov.');
        $this->assertSame(1, $newDetail->viewData('totalLatihan'));
        $this->assertSame(0, $newDetail->viewData('hadirPj'));
        $this->assertSame(1, $newDetail->viewData('totalLibur'));
        $this->assertSame('sejak 15 Nov 2026', $newDetail->viewData('pjNote'));

        // Tanpa pj_id → default PJ yang bertugas di akhir bulan (PJ baru).
        $defaultDetail = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitA->id,
            'month' => '2026-11',
        ]));
        $defaultDetail->assertOk();
        $this->assertSame('PJ Baru', $defaultDetail->viewData('pjName'));

        // pj_id yang bukan PJ unit ini pada bulan tsb → 403.
        $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $this->unitA->id,
            'month' => '2026-11',
            'pj_id' => $this->otherCoach->id,
        ]))->assertForbidden();
    }

    public function test_unit_pj_history_record_initial_dan_record_change(): void
    {
        UnitPjHistory::recordInitial($this->unitA->id, $this->pjCoach->id, Carbon::parse('2026-01-01'), 'user-1');

        $rows = UnitPjHistory::where('unit_id', $this->unitA->id)->get();
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]->effective_to);

        $coachC = Coach::create(['name' => 'PJ Pengganti']);
        UnitPjHistory::recordChange($this->unitA->id, $coachC->id, Carbon::parse('2026-11-15'), 'user-1');

        $rows = UnitPjHistory::where('unit_id', $this->unitA->id)->orderBy('effective_from')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('2026-01-01', $rows[0]->effective_from->toDateString());
        $this->assertSame('2026-11-14', $rows[0]->effective_to->toDateString());
        $this->assertSame($coachC->id, $rows[1]->pj_id);
        $this->assertSame('2026-11-15', $rows[1]->effective_from->toDateString());
        $this->assertNull($rows[1]->effective_to);
        $this->assertSame(UnitPjHistory::SOURCE_UPDATE, $rows[1]->source);

        // Ganti lagi di hari yang sama → episode hari itu dipakai ulang (tidak menumpuk).
        $coachD = Coach::create(['name' => 'PJ Sementara']);
        UnitPjHistory::recordChange($this->unitA->id, $coachD->id, Carbon::parse('2026-11-15'), 'user-1');
        $rows = UnitPjHistory::where('unit_id', $this->unitA->id)->orderBy('effective_from')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($coachD->id, $rows[1]->pj_id);

        // Ganti berikutnya menutup episode aktif.
        $coachE = Coach::create(['name' => 'PJ Akhir']);
        UnitPjHistory::recordChange($this->unitA->id, $coachE->id, Carbon::parse('2026-12-01'), 'user-1');
        $rows = UnitPjHistory::where('unit_id', $this->unitA->id)->orderBy('effective_from')->get();
        $this->assertCount(3, $rows);
        $this->assertSame('2026-11-30', $rows[1]->effective_to->toDateString());
        $this->assertSame('2026-12-01', $rows[2]->effective_from->toDateString());
        $this->assertNull($rows[2]->effective_to);
    }

    public function test_perintah_backfill_menyusun_riwayat_dari_kontribusi_dan_idempotent(): void
    {
        $coachC = Coach::create(['name' => 'PJ Unit C']);

        // Unit A: kontribusi 2026-01 & 2026-02 pjCoach, 2026-04 otherCoach (= pj sekarang).
        DB::table('units')->where('id', $this->unitA->id)->update([
            'pj_id' => $this->otherCoach->id,
            'updated_at' => '2026-05-01 10:00:00',
        ]);
        $this->contribution($this->unitA->id, '2026-01', $this->pjCoach->id);
        $this->contribution($this->unitA->id, '2026-02', $this->pjCoach->id);
        $this->contribution($this->unitA->id, '2026-04', $this->otherCoach->id);

        // Unit B: tanpa kontribusi, created_at lama.
        DB::table('units')->where('id', $this->unitB->id)->update(['created_at' => '2026-01-09 10:00:00']);

        // Unit C: kontribusi terakhir 2026-01 pjCoach, pj sekarang coachC, updated_at 2026-03-10.
        $unitC = Unit::create([
            'name' => 'Unit C',
            'training_day' => 'Thursday',
            'pj_id' => $coachC->id,
            'is_active' => true,
        ]);
        DB::table('units')->where('id', $unitC->id)->update(['updated_at' => '2026-03-10 08:00:00']);
        $this->contribution($unitC->id, '2026-01', $this->pjCoach->id);

        $this->artisan('pj-history:backfill')->assertExitCode(0);

        $rowsA = UnitPjHistory::where('unit_id', $this->unitA->id)->orderBy('effective_from')->get();
        $this->assertCount(2, $rowsA);
        $this->assertSame($this->pjCoach->id, $rowsA[0]->pj_id);
        $this->assertSame('2026-01-01', $rowsA[0]->effective_from->toDateString());
        $this->assertSame('2026-03-31', $rowsA[0]->effective_to->toDateString());
        $this->assertSame(UnitPjHistory::SOURCE_BACKFILL, $rowsA[0]->source);
        $this->assertSame($this->otherCoach->id, $rowsA[1]->pj_id);
        $this->assertSame('2026-04-01', $rowsA[1]->effective_from->toDateString());
        $this->assertNull($rowsA[1]->effective_to);

        $rowsB = UnitPjHistory::where('unit_id', $this->unitB->id)->get();
        $this->assertCount(1, $rowsB);
        $this->assertSame('2026-01-09', $rowsB[0]->effective_from->toDateString());
        $this->assertSame($this->otherCoach->id, $rowsB[0]->pj_id);
        $this->assertSame(UnitPjHistory::SOURCE_INITIAL, $rowsB[0]->source);

        $rowsC = UnitPjHistory::where('unit_id', $unitC->id)->orderBy('effective_from')->get();
        $this->assertCount(2, $rowsC);
        $this->assertSame($this->pjCoach->id, $rowsC[0]->pj_id);
        $this->assertSame('2026-03-09', $rowsC[0]->effective_to->toDateString(), 'Ditutup sehari sebelum updated_at.');
        $this->assertSame($coachC->id, $rowsC[1]->pj_id);
        $this->assertSame('2026-03-10', $rowsC[1]->effective_from->toDateString());
        $this->assertNull($rowsC[1]->effective_to);
        $this->assertSame(UnitPjHistory::SOURCE_UPDATE, $rowsC[1]->source);

        // Idempotent: dijalankan ulang tanpa --force tidak menambah baris.
        $total = UnitPjHistory::count();
        $this->artisan('pj-history:backfill')->assertExitCode(0);
        $this->assertSame($total, UnitPjHistory::count());

        // --force: susun ulang, hasil tetap sama.
        $this->artisan('pj-history:backfill', ['--force' => true])->assertExitCode(0);
        $this->assertSame($total, UnitPjHistory::count());
        $this->assertCount(2, UnitPjHistory::where('unit_id', $this->unitA->id)->get());
    }

    public function test_perintah_set_riwayat_pj_dan_backfill_force_tidak_menimpa_episode_manual(): void
    {
        // Koreksi manual (pola kasus Pegadungan 01): Unit A 2 episode, ganti PJ 15 Nov.
        $this->artisan('pj-history:set', [
            'unit' => 'Unit A',
            'episodes' => ['2025-11-01=PJ Satu', '2026-11-15=Pelatih Lain'],
        ])->assertExitCode(0);

        $rows = UnitPjHistory::where('unit_id', $this->unitA->id)->orderBy('effective_from')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($this->pjCoach->id, $rows[0]->pj_id);
        $this->assertSame('2025-11-01', $rows[0]->effective_from->toDateString());
        $this->assertSame('2026-11-14', $rows[0]->effective_to->toDateString());
        $this->assertSame(UnitPjHistory::SOURCE_MANUAL, $rows[0]->source);
        $this->assertSame($this->otherCoach->id, $rows[1]->pj_id);
        $this->assertSame('2026-11-15', $rows[1]->effective_from->toDateString());
        $this->assertNull($rows[1]->effective_to);
        $this->assertSame(UnitPjHistory::SOURCE_MANUAL, $rows[1]->source);
        $this->assertSame($this->otherCoach->id, DB::table('units')->where('id', $this->unitA->id)->value('pj_id'));

        // Laporan November: Unit A terpecah 2 baris sesuai episode manual.
        $res = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));
        $reportRows = collect($res->viewData('units'))->where('unit_id', $this->unitA->id)->values();
        $this->assertCount(2, $reportRows);
        $this->assertSame('PJ Satu', $reportRows[0]['pj_name']);
        $this->assertSame(2, $reportRows[0]['months']['2026-11']['total_latihan']);
        $this->assertSame(1, $reportRows[0]['months']['2026-11']['hadir_pj']);
        $this->assertSame('Pelatih Lain', $reportRows[1]['pj_name']);
        $this->assertSame(1, $reportRows[1]['months']['2026-11']['total_latihan']);
        $this->assertSame(0, $reportRows[1]['months']['2026-11']['hadir_pj']);

        // backfill --force tidak menimpa unit yang punya episode manual.
        $this->artisan('pj-history:backfill', ['--force' => true])->assertExitCode(0);

        $after = UnitPjHistory::where('unit_id', $this->unitA->id)->orderBy('effective_from')->get();
        $this->assertCount(2, $after);
        $this->assertSame($this->pjCoach->id, $after[0]->pj_id);
        $this->assertSame('2026-11-14', $after[0]->effective_to->toDateString());
        $this->assertSame($this->otherCoach->id, $after[1]->pj_id);
        $this->assertSame('2026-11-15', $after[1]->effective_from->toDateString());
        $this->assertNull($after[1]->effective_to);
        $this->assertSame(UnitPjHistory::SOURCE_MANUAL, $after[1]->source);

        // Unit lain (tanpa manual) tetap di-backfill.
        $this->assertCount(1, UnitPjHistory::where('unit_id', $this->unitB->id)->get());
    }

    /**
     * Bikin satu kontribusi + detail is_pj=1 untuk unit & periode tertentu.
     */
    private function contribution(string $unitId, string $periode, string $pjId): void
    {
        $contributionId = (string) Str::uuid();

        DB::table('contributions')->insert([
            'id' => $contributionId,
            'unit_id' => $unitId,
            'periode' => $periode,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);

        DB::table('contribution_details')->insert([
            'id' => (string) Str::uuid(),
            'contribution_id' => $contributionId,
            'coach_id' => $pjId,
            'is_pj' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);
    }

    public function test_tanpa_permission_mendapat_403(): void
    {
        $user = User::create([
            'fullname' => 'Tanpa Izin',
            'email' => 'noperm@example.test',
            'password' => bcrypt('secret'),
            'role' => 'pj-unit',
        ]);

        $this->actingAs($user)
            ->get(route('report.pj.attendance.percentage.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('report.pj.attendance.percentage.detail', [
                'unit_id' => $this->unitA->id,
                'month' => '2026-11',
            ]))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('report.pj.attendance.percentage.export-md', [
                'start_period' => '2026-11',
                'end_period' => '2026-11',
            ]))
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('report.pj.attendance.percentage.export-pdf', [
                'start_period' => '2026-11',
                'end_period' => '2026-11',
            ]))
            ->assertForbidden();
    }

    public function test_export_pdf_menghasilkan_file_pdf_a4_landscape_dan_mengikuti_sort(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.export-pdf', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
            'sort' => 'total_unit',
            'metric' => 'persen',
            'direction' => 'desc',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString(
            'Presentase_Kehadiran_PJ_2026-11_2026-11.pdf',
            (string) $response->headers->get('content-disposition'),
        );

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(1000, strlen($content));
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+841\.\d+\s+595\.\d+\s*\]/', $content);

        // Rentang panjang (> 6 bulan) memakai A3 landscape agar kolom tetap terbaca.
        $long = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.export-pdf', [
            'start_period' => '2026-01',
            'end_period' => '2026-12',
        ]));
        $long->assertOk();
        $this->assertStringStartsWith('%PDF-', $long->getContent());
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+1190\.\d+\s+841\.\d+\s*\]/', $long->getContent());
    }

    public function test_role_pj_unit_hanya_melihat_unit_yang_dipimpinnya(): void
    {
        $pjUser = User::create([
            'fullname' => 'PJ Unit A',
            'email' => 'pj@example.test',
            'password' => bcrypt('secret'),
            'role' => 'pj-unit',
            'coach_id' => $this->pjCoach->id,
        ]);
        $pjUser->assignRole('pj-unit');
        $pjUser->givePermissionTo('report-pj-attendance_list');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $index = $this->actingAs($pjUser)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $index->assertOk();
        $unitIds = collect($index->viewData('units'))->pluck('unit_id')->unique()->values()->all();
        $this->assertSame([$this->unitA->id], $unitIds);

        $this->actingAs($pjUser)
            ->get(route('report.pj.attendance.percentage.detail', [
                'unit_id' => $this->unitB->id,
                'month' => '2026-11',
            ]))
            ->assertForbidden();

        $this->actingAs($pjUser)
            ->get(route('report.pj.attendance.percentage.detail', [
                'unit_id' => $this->unitA->id,
                'month' => '2026-11',
            ]))
            ->assertOk();
    }

    public function test_periode_tidak_valid_ditolak_dengan_pesan_validasi(): void
    {
        $indexRoute = route('report.pj.attendance.percentage.index');
        $exportRoute = route('report.pj.attendance.percentage.export-md');

        $this->actingAs($this->admin)
            ->from($indexRoute)
            ->get($indexRoute . '?start_period=abc&end_period=2026-11')
            ->assertRedirect()
            ->assertSessionHasErrors('start_period');

        $this->actingAs($this->admin)
            ->from($indexRoute)
            ->get($indexRoute . '?start_period=2026-12&end_period=2026-11')
            ->assertRedirect()
            ->assertSessionHasErrors('end_period');

        $this->actingAs($this->admin)
            ->from($indexRoute)
            ->get($indexRoute . '?start_period=2024-01&end_period=2026-06')
            ->assertRedirect()
            ->assertSessionHasErrors('end_period');

        $this->actingAs($this->admin)
            ->from($indexRoute)
            ->get($exportRoute . '?start_period=abc&end_period=2026-11')
            ->assertRedirect()
            ->assertSessionHasErrors('start_period');
    }
}
