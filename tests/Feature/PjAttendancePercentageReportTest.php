<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceDetail;
use App\Models\Coach;
use App\Models\Unit;
use App\Models\User;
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

        $detailA->assertSee('Kehadiran PJ di Unit Lain');
        $detailA->assertSee('Unit C');
        $this->assertSame(67, $detailA->viewData('persentase'), 'Persentase modal tetap memakai kehadiran di unit sendiri.');

        $detailC = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.detail', [
            'unit_id' => $unitC->id,
            'month' => '2026-11',
        ]));

        $detailC->assertOk();
        $this->assertTrue($detailC->viewData('outsideRows')->isEmpty());
        $detailC->assertSee('tidak tercatat hadir di unit lain');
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
            '| 1 | Unit A | PJ Satu | 2/3 (libur 1 kali) | 0/3 (libur 1 kali) | 2 (67%) | 0 (0%) |',
            $md,
        );
        $this->assertStringContainsString(
            '| 2 | Unit B (Nonaktif) | Pelatih Lain | - | - | 0 | 2 (100%) |',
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
