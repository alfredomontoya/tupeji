<?php

namespace App\Models;

use Database\Factories\BsisaQueryResultFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BsisaQueryResult extends Model
{
    /** @use HasFactory<BsisaQueryResultFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'bsisa_query_id',
        'bsisa_vehicle_id',
        'position',
        'raw_snapshot',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'raw_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<BsisaQuery, $this> */
    public function bsisaQuery(): BelongsTo
    {
        return $this->belongsTo(BsisaQuery::class);
    }

    /** @return BelongsTo<BsisaVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(BsisaVehicle::class, 'bsisa_vehicle_id');
    }
}
