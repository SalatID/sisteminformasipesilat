<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ts extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'name',
        'alias',
        'ts_seq',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [];

    // Relations

    /**
     * Tarif per jenjang. Jenjang tanpa varian tidak bisa dipakai coach.
     */
    public function variants(): HasMany
    {
        return $this->hasMany(TsVariant::class, 'ts_id')->orderBy('code');
    }

    public function coaches()
    {
        return $this->hasMany(Coach::class);
    }
}