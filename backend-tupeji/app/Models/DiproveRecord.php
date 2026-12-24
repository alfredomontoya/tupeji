<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiproveRecord extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'diprove_lookup_id',
        'placa',
        'clase',
        'anio',
        'marca',
        'chasis_vin',
        'motor',
        'datos_tecnicos',
        'resultado_peritaje',
        'foto',
        'pestanas_inferiores',
        'raw_payload',
        'fetched_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'datos_tecnicos' => 'array',
            'resultado_peritaje' => 'array',
            'foto' => 'array',
            'pestanas_inferiores' => 'array',
            'raw_payload' => 'array',
            'fetched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DiproveLookup, $this> */
    public function lookup(): BelongsTo
    {
        return $this->belongsTo(DiproveLookup::class, 'diprove_lookup_id');
    }
}
