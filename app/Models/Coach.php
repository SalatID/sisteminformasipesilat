<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

class Coach extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public $table='coachs';

    protected $fillable = [
        'name',
        'ts_id',
        'ts_variant_id',
        'nomor_whatsapp',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [];

    // Relations
    public function attendanceDetails()
    {
        return $this->hasMany(AttendanceDetail::class);
    }

    public function contributionDetails()
    {
        return $this->hasMany(ContributionDetail::class);
    }

    public function exams()
    {
        return $this->hasMany(Exam::class, 'examinee_id')->where('examinee_type', 'coach');
    }

    public function ts()
    {
        return $this->belongsTo(Ts::class, 'ts_id');
    }

    /**
     * Varian tarif jenjang (mis. ST A / ST B). Wajib ada untuk perhitungan
     * kontribusi; `ts` tetap menjadi identitas tingkatan sabuk.
     */
    public function tsVariant()
    {
        return $this->belongsTo(TsVariant::class, 'ts_variant_id');
    }

    /**
     * Multiplier kontribusi coach ini (desimal, bukan integer).
     */
    public function contributionMultiplier(): float
    {
        return (float) ($this->tsVariant->multiplier ?? 0);
    }

    public function coachs()
    {
        return $this->belongsTo(Coach::class);
    }

    public function users()
    {
        return $this->hasMany(User::class, 'coach_id');
    }
}