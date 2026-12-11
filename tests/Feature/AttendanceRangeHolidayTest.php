<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceDetail;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\UsesAttendanceRangeDatabase;
use Tests\TestCase;

/**
 * Input libur latihan per rentang tanggal (libur semester / libur ramadhan).
 *
 * Rencana: `docs/rencana-implementasi-libur-rentang-tanggal.md` §10.
 * Yang dijaga test ini: hanya baris libur yang dibuat, tanggal digenerate dari
 * `units.training_day`, tanggal yang sudah ada dilewati, `training` ditolak, dan
 * undo tidak pernah menyentuh baris latihan.
 */
class AttendanceRangeHolidayTest extends TestCase
{
    use UsesAttendanceRangeDatabase;

    private User $user;

    private Unit $saturdayUnit;

    private Unit $tuesdayUnit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareAttendanceRangeDatabase();

        $this->user = User::create([
            'fullname' => 'Admin Absensi',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
        ]);

        $this->user->givePermissionTo(['attendance-coach_create', 'attendance-coach_delete']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->saturdayUnit = Unit::create([
            'name' => 'SDN Contoh Sabtu',
            'training_day' => 'Saturday',
            'is_active' => true,
        ]);

        $this->tuesdayUnit = Unit::create([
            'name' => 'SDN Contoh Selasa',
            'training_day' => 'Tuesday',
            'is_active' => true,
        ]);
    }

    public function test_rentang_membuat_satu_baris_per_hari_jadwal(): void
    {
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'school_holiday',
                'reason' => 'Libur Semester',
                'only_training_days' => '1',
            ])
            ->assertRedirect(route('attendance.coach.index'))
            ->assertSessionHas('error', false);

        $rows = Attendance::where('unit_id', $this->saturdayUnit->id)
            ->orderBy('attendance_date')
            ->get();

        // Sabtu pada 1–31 Des 2026: 5, 12, 19, 26.
        $this->assertCount(4, $rows);
        $this->assertSame(
            ['2026-12-05', '2026-12-12', '2026-12-19', '2026-12-26'],
            $rows->map(fn (Attendance $row) => $row->attendance_date->toDateString())->all(),
        );
        $this->assertSame(['school_holiday'], $rows->pluck('attendance_status')->unique()->values()->all());
        $this->assertSame(['Libur Semester'], $rows->pluck('reason')->unique()->values()->all());
    }

    public function test_contoh_rencana_lima_tanggal_selasa(): void
    {
        // Contoh 1 di dokumen: 15 Des 2026 – 15 Jan 2027 untuk unit hari Selasa.
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->tuesdayUnit->id,
                'start_date' => '2026-12-15',
                'end_date' => '2027-01-15',
                'attendance_status' => 'school_holiday',
                'reason' => 'Libur Semester',
            ])
            ->assertSessionHas('error', false);

        $dates = Attendance::where('unit_id', $this->tuesdayUnit->id)
            ->orderBy('attendance_date')
            ->get()
            ->map(fn (Attendance $row) => $row->attendance_date->toDateString())
            ->all();

        $this->assertSame(
            ['2026-12-15', '2026-12-22', '2026-12-29', '2027-01-05', '2027-01-12'],
            $dates,
        );
    }

    public function test_tanggal_yang_sudah_punya_libur_dilewati(): void
    {
        $this->seedHoliday('2026-12-05', 'ramadhan_break', 'Libur Puasa');

        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'school_holiday',
                'reason' => 'Libur Semester',
            ])
            ->assertSessionHas('error', false);

        $rows = Attendance::where('unit_id', $this->saturdayUnit->id)->get();

        $this->assertCount(4, $rows, 'Tidak boleh ada baris dobel untuk tanggal yang sudah ada.');
        $this->assertSame(
            'ramadhan_break',
            Attendance::where('unit_id', $this->saturdayUnit->id)
                ->whereDate('attendance_date', '2026-12-05')
                ->first()
                ->attendance_status,
            'Baris libur yang sudah ada tidak boleh ditimpa.',
        );
    }

    public function test_baris_training_dengan_detail_tidak_disentuh(): void
    {
        $training = $this->seedHoliday('2026-12-12', 'training', null);
        AttendanceDetail::create([
            'attendance_id' => $training->id,
            'coach_id' => (string) Str::uuid(),
            'created_by' => (string) $this->user->id,
        ]);

        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'school_holiday',
                'reason' => 'Libur Semester',
            ])
            ->assertSessionHas('error', false)
            ->assertSessionHas('message', fn (string $message) => str_contains($message, 'sudah ada laporan latihan'));

        $training->refresh();

        $this->assertSame('training', $training->attendance_status);
        $this->assertSame(1, AttendanceDetail::where('attendance_id', $training->id)->count());
        $this->assertSame(
            3,
            Attendance::where('unit_id', $this->saturdayUnit->id)->where('attendance_status', 'school_holiday')->count(),
            'Hanya tanggal tanpa baris existing yang dibuat (26, 19, 5).',
        );
    }

    public function test_status_training_ditolak_di_mode_rentang(): void
    {
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'training',
                'reason' => 'Coba curang',
            ])
            ->assertSessionHasErrors('attendance_status');

        $this->assertSame(0, Attendance::count());
    }

    public function test_rentang_tidak_valid_ditolak(): void
    {
        // Tanggal akhir sebelum tanggal mulai.
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-31',
                'end_date' => '2026-12-01',
                'attendance_status' => 'school_holiday',
                'reason' => 'Salah urutan',
            ])
            ->assertSessionHasErrors('end_date');

        // Lebih dari 62 hari.
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-01-01',
                'end_date' => '2026-06-30',
                'attendance_status' => 'school_holiday',
                'reason' => 'Terlalu panjang',
            ])
            ->assertSessionHas('error', true);

        $this->assertSame(0, Attendance::count());
    }

    public function test_baris_hasil_bulk_memakai_penanda_notifikasi_dan_pelaku_yang_benar(): void
    {
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'ramadhan_break',
                'reason' => 'Libur Puasa',
            ]);

        $rows = Attendance::where('unit_id', $this->saturdayUnit->id)->get();

        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->assertFalse($row->is_notif_send, 'Baris libur tidak boleh memicu notifikasi laporan.');
            $this->assertSame((string) $this->user->id, (string) $row->report_maker_id);
            $this->assertSame((string) $this->user->id, (string) $row->created_by);
            $this->assertSame(0, $row->new_member_cnt);
            $this->assertSame(0, $row->old_member_cnt);
        }
    }

    public function test_undo_hanya_menghapus_baris_libur_di_dalam_rentang(): void
    {
        $this->seedHoliday('2026-11-28', 'school_holiday', 'Libur Semester');
        $this->seedHoliday('2026-12-12', 'training', null);
        $this->seedHoliday('2026-12-19', 'school_holiday', 'Libur Semester');
        $this->seedHoliday('2027-01-02', 'school_holiday', 'Libur Semester');

        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.delete'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
            ])
            ->assertSessionHas('error', false);

        $this->assertSame(
            ['2026-11-28', '2027-01-02'],
            Attendance::where('unit_id', $this->saturdayUnit->id)
                ->where('attendance_status', 'school_holiday')
                ->orderBy('attendance_date')
                ->get()
                ->map(fn (Attendance $row) => $row->attendance_date->toDateString())
                ->all(),
            'Libur di luar rentang harus tetap ada.',
        );

        $this->assertSame(
            1,
            Attendance::where('unit_id', $this->saturdayUnit->id)->where('attendance_status', 'training')->count(),
            'Baris latihan tidak boleh ikut terhapus.',
        );

        $this->assertSame(
            1,
            Attendance::withTrashed()
                ->where('unit_id', $this->saturdayUnit->id)
                ->whereDate('attendance_date', '2026-12-19')
                ->whereNotNull('deleted_at')
                ->count(),
            'Baris dalam rentang harus ter-soft-delete, bukan hilang permanen.',
        );
    }

    public function test_peringatan_kontribusi_muncul_bila_periode_sudah_dihitung(): void
    {
        DB::table('contributions')->insert([
            'id' => (string) Str::uuid(),
            'unit_id' => $this->saturdayUnit->id,
            'periode' => '2026-12',
            'contribution_amount' => 800000,
            'pj_share' => 520000,
            'kas_share' => 160000,
            'saving_share' => 120000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'school_holiday',
                'reason' => 'Libur Semester',
            ])
            ->assertSessionHas('message', fn (string $message) => str_contains($message, 'kontribusi periode 2026-12'));
    }

    public function test_jalur_satu_tanggal_lama_tetap_berjalan(): void
    {
        $this->actingAs($this->user)
            ->post(route('attendance.coach.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'attendance_date' => '2026-12-05',
                'attendance_status' => 'cancelled',
                'reason' => 'Hujan',
            ])
            ->assertRedirect(route('attendance.coach.index'))
            ->assertSessionHas('error', false);

        $row = Attendance::where('unit_id', $this->saturdayUnit->id)->first();

        $this->assertNotNull($row);
        $this->assertSame('cancelled', $row->attendance_status);
        $this->assertSame('Hujan', $row->reason);
        $this->assertSame(
            '2026-12-05',
            $row->attendance_date->toDateString(),
            'Jalur satu tanggal tidak boleh ikut memakai logika rentang.',
        );
        $this->assertSame(1, Attendance::count());
    }

    public function test_single_tanggal_yang_sudah_ada_ditolak(): void
    {
        // single dulu
        $this->actingAs($this->user)
            ->post(route('attendance.coach.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'attendance_date' => '2026-12-05',
                'attendance_status' => 'cancelled',
                'reason' => 'Hujan',
            ])
            ->assertSessionHas('error', false);

        // single lagi untuk tanggal yang sama → harus ditolak, bukan membuat baris kedua
        $this->actingAs($this->user)
            ->post(route('attendance.coach.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'attendance_date' => '2026-12-05',
                'attendance_status' => 'training',
                'reason' => null,
            ])
            ->assertSessionHas('error', true)
            ->assertSessionHas('message', fn (string $message) => str_contains($message, 'sudah ada')
                && str_contains($message, 'Diliburkan Pelatih'));

        $this->assertSame(1, Attendance::count(), 'Input ulang tidak boleh menambah baris.');
        $this->assertSame(
            'cancelled',
            Attendance::whereDate('attendance_date', '2026-12-05')->value('attendance_status'),
            'Baris lama tidak boleh ditimpa oleh input yang ditolak.',
        );
    }

    public function test_single_tanggal_setelah_libur_massal_ditolak(): void
    {
        $this->actingAs($this->user)
            ->post(route('attendance.coach.range.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'attendance_status' => 'school_holiday',
                'reason' => 'Libur Semester',
            ])
            ->assertSessionHas('error', false);

        $this->assertSame(4, Attendance::count());

        $this->actingAs($this->user)
            ->post(route('attendance.coach.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'attendance_date' => '2026-12-19',
                'attendance_status' => 'cancelled',
                'reason' => 'Hujan',
            ])
            ->assertSessionHas('error', true);

        $this->assertSame(4, Attendance::count(), 'Tanggal hasil libur massal tidak boleh jadi dobel.');
        $this->assertSame(1, Attendance::whereDate('attendance_date', '2026-12-19')->count());
        $this->assertSame(
            'school_holiday',
            Attendance::whereDate('attendance_date', '2026-12-19')->value('attendance_status'),
        );
    }

    public function test_single_tanggal_boleh_dibuat_lagi_setelah_baris_lama_dihapus(): void
    {
        $old = $this->seedHoliday('2026-12-05', 'cancelled', 'Hujan');
        $old->deleted_by = (string) $this->user->id;
        $old->save();
        $old->delete();

        $this->actingAs($this->user)
            ->post(route('attendance.coach.store'), [
                'unit_id' => $this->saturdayUnit->id,
                'attendance_date' => '2026-12-05',
                'attendance_status' => 'cancelled',
                'reason' => 'Hujan susulan',
            ])
            ->assertSessionHas('error', false);

        $this->assertSame(
            1,
            Attendance::whereDate('attendance_date', '2026-12-05')->count(),
            'Baris soft-deleted tidak boleh menghalangi input baru.',
        );
    }

    private function seedHoliday(string $date, string $status, ?string $reason): Attendance
    {
        return Attendance::create([
            'unit_id' => $this->saturdayUnit->id,
            'attendance_date' => $date,
            'attendance_status' => $status,
            'reason' => $reason,
            'new_member_cnt' => 0,
            'old_member_cnt' => 0,
            'report_maker_id' => (string) $this->user->id,
            'created_by' => (string) $this->user->id,
            'is_notif_send' => false,
        ]);
    }
}
