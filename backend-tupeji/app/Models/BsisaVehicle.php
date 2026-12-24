<?php

namespace App\Models;

use Database\Factories\BsisaVehicleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BsisaVehicle extends Model
{
    /** @use HasFactory<BsisaVehicleFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'external_key',
        'placa',
        'barcode',
        'copia_placa',
        'marca',
        'lugar_registro',
        'fecha_registro',
        'mensaje',
        'raw_data',
        'first_seen_at',
        'last_seen_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_registro' => 'date',
            'raw_data' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return HasMany<BsisaQueryResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(BsisaQueryResult::class);
    }

    /** @return HasMany<BsisaFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(BsisaFile::class);
    }
}
