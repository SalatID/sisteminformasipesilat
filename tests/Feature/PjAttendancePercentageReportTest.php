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
 * Laporan persentase kehadiran PJ per unit per bulan.
 *
 * Rencana: `docs/rencana-implementasi-persentase-kehadiran-pj.md` §10.
 * Yang dijaga test ini: perhitungan (denominator hanya sesi `training`, PJ hadir
 * dari `attendance_details`), baris libur tidak dihitung dan diberitahukan,
 * total 0 → "-", otorisasi 403, scoping role `pj-unit`, dan validasi periode.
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

    public function test_admin_melihat_ringkasan_kehadiran_pj_per_unit_bulan(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $response->assertOk();

        $rows = collect($response->viewData('rows'));
        $this->assertCount(2, $rows, 'Satu baris per unit untuk bulan yang dipilih.');

        $rowA = $rows->firstWhere(fn ($row) => $row['unit_id'] === $this->unitA->id);
        $this->assertSame('Unit A', $rowA['unit_name']);
        $this->assertSame('PJ Satu', $rowA['pj_name']);
        $this->assertSame('2026-11', $rowA['month']);
        $this->assertSame(3, $rowA['total_latihan']);
        $this->assertSame(2, $rowA['hadir_pj']);
        $this->assertSame(1, $rowA['total_libur']);
        $this->assertSame(67, $rowA['persentase']);

        $rowB = $rows->firstWhere(fn ($row) => $row['unit_id'] === $this->unitB->id);
        $this->assertSame('Pelatih Lain', $rowB['pj_name']);
        $this->assertSame(0, $rowB['total_latihan']);
        $this->assertNull($rowB['persentase'], 'Tanpa latihan, persentase harus kosong (bukan 0%).');
        $this->assertFalse($rowB['unit_active']);

        $response->assertSee('67%');
        $response->assertSee('1 hari libur');
        $response->assertSee('Nonaktif');
        $response->assertSee('November 2026');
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

    public function test_unit_tanpa_latihan_mendapat_persentase_minus_dan_detail_kosong(): void
    {
        $index = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-11',
        ]));

        $rowB = collect($index->viewData('rows'))->firstWhere('unit_id', $this->unitB->id);
        $this->assertNull($rowB['persentase']);
        $index->assertDontSee('badge-success">0%', false);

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

    public function test_rentang_beberapa_bulan_menghasilkan_satu_baris_per_unit_per_bulan(): void
    {
        $response = $this->actingAs($this->admin)->get(route('report.pj.attendance.percentage.index', [
            'start_period' => '2026-11',
            'end_period' => '2026-12',
        ]));

        $response->assertOk();

        $rows = collect($response->viewData('rows'));
        $this->assertCount(4, $rows, '2 unit x 2 bulan.');

        $december = $rows->first(fn ($row) => $row['unit_id'] === $this->unitA->id && $row['month'] === '2026-12');
        $this->assertSame(1, $december['total_latihan']);
        $this->assertSame(1, $december['hadir_pj']);
        $this->assertSame(100, $december['persentase']);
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
        $unitIds = collect($index->viewData('rows'))->pluck('unit_id')->unique()->values()->all();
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
    }
}
