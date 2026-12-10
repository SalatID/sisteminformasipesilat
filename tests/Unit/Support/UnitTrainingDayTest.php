<?php

namespace Tests\Unit\Support;

use App\Models\Unit;
use App\Services\Notification\MissingAttendanceCollector;
use PHPUnit\Framework\TestCase;

/**
 * Parser jadwal latihan adalah satu sumber (`Unit::dayOfWeeks()`), dipakai oleh
 * input libur per rentang dan oleh `MissingAttendanceCollector`. Test ini menjaga
 * keduanya tetap menghasilkan output identik.
 */
class UnitTrainingDayTest extends TestCase
{
    public function test_nama_hari_inggris_dikenali(): void
    {
        $this->assertSame([6], Unit::dayOfWeeks('Saturday'));
        $this->assertSame([2], Unit::dayOfWeeks('Tuesday'));
        $this->assertSame([2, 6], Unit::dayOfWeeks('Tuesday,Saturday'));
    }

    public function test_nama_hari_indonesia_dikenali(): void
    {
        $this->assertSame([1, 3], Unit::dayOfWeeks('Senin, Rabu'));
        $this->assertSame([5], Unit::dayOfWeeks('Jum\'at'));
        $this->assertSame([0], Unit::dayOfWeeks('Ahad'));
    }

    public function test_campuran_besar_kecil_dan_spasi_dinormalkan(): void
    {
        $this->assertSame([1, 6], Unit::dayOfWeeks('  MONDAY ,  sabtu '));
        $this->assertSame([2], Unit::dayOfWeeks('selasa,selasa'), 'Duplikat hari harus dibuang.');
    }

    public function test_nilai_kosong_atau_tidak_dikenal_menghasilkan_array_kosong(): void
    {
        $this->assertSame([], Unit::dayOfWeeks(null));
        $this->assertSame([], Unit::dayOfWeeks(''));
        $this->assertSame([], Unit::dayOfWeeks('   '));
        $this->assertSame([], Unit::dayOfWeeks('Hari Libur'));
        $this->assertSame([2], Unit::dayOfWeeks('Selasa, Hari Libur'), 'Hari tak dikenal diabaikan, sisanya tetap.');
    }

    public function test_collector_mendelegasikan_ke_model_unit(): void
    {
        $collector = new MissingAttendanceCollector();

        foreach (['Saturday', 'Tuesday,Saturday', 'Senin, Rabu', null, 'Hari Libur'] as $value) {
            $this->assertSame(
                Unit::dayOfWeeks($value),
                $collector->dayOfWeeks($value),
                'Output collector harus identik dengan Unit::dayOfWeeks().',
            );
        }
    }

    public function test_label_jadwal_untuk_ui(): void
    {
        $unit = new Unit(['training_day' => 'Tuesday,Saturday']);

        $this->assertSame('Selasa, Sabtu', $unit->trainingDayLabel());

        $unit = new Unit(['training_day' => null]);

        $this->assertSame('', $unit->trainingDayLabel());
    }
}
