<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

class Unit extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'name',
        'training_day',
        'pj_id',
        'training_hours_start',
        'training_hours_end',
        'paid_fee_type',
        'paid_periode',
        'school_pic_name',
        'school_pic_number',
        'school_level',
        'school_pic_occupation',
        'joined_date',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
        'is_active',
    ];

    protected $casts = [
        'training_hours_start' => 'datetime:H:i',
        'training_hours_end' => 'datetime:H:i',
        'joined_date' => 'date',
        'is_active' => 'boolean',
    ];

    /**
     * Nama hari (Inggris & Indonesia) → nomor hari Carbon (0=Minggu … 6=Sabtu).
     *
     * Menerima keduanya karena `units.training_day` diisi nama Inggris
     * (`Saturday`, `Tuesday,Saturday`), sementara operator kadang menulis
     * nama Indonesia (`Senin, Rabu`).
     *
     * @var array<string, int>
     */
    public const DAY_NAMES = [
        'sunday' => 0, 'minggu' => 0, 'ahad' => 0,
        'monday' => 1, 'senin' => 1,
        'tuesday' => 2, 'selasa' => 2,
        'wednesday' => 3, 'rabu' => 3,
        'thursday' => 4, 'kamis' => 4,
        'friday' => 5, 'jumat' => 5, 'jum\'at' => 5,
        'saturday' => 6, 'sabtu' => 6,
    ];

    /**
     * `training_day` (`"Monday,Wednesday"`) → nomor hari Carbon.
     *
     * Satu-satunya parser jadwal latihan di aplikasi ini. `Carbon::parse('next Minggu')`
     * TIDAK didukung (gagal di PHP), jadi konversi nama hari selalu lewat tabel di atas.
     *
     * @return array<int, int>  contoh: [1, 3]
     */
    public static function dayOfWeeks(?string $trainingDay): array
    {
        if ($trainingDay === null || trim($trainingDay) === '') {
            return [];
        }

        $result = [];

        foreach (explode(',', $trainingDay) as $day) {
            $dow = self::DAY_NAMES[strtolower(trim($day))] ?? null;

            if ($dow !== null) {
                $result[] = $dow;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * Label jadwal latihan untuk ditampilkan, mis. "Selasa, Sabtu".
     * Mengembalikan string kosong bila jadwal tidak dikenal.
     */
    public function trainingDayLabel(): string
    {
        $labels = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

        return implode(', ', array_map(
            fn (int $dow) => $labels[$dow] ?? '-',
            self::dayOfWeeks($this->training_day),
        ));
    }

    // Relations
    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function pj()
    {
        return $this->belongsTo(Coach::class, 'pj_id');
    }
}