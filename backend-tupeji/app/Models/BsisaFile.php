<?php

namespace App\Models;

use Database\Factories\BsisaFileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BsisaFile extends Model
{
    /** @use HasFactory<BsisaFileFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'bsisa_vehicle_id',
        'bsisa_query_id',
        'blob_id',
        'kind',
        'access_token',
        'file_name',
        'position',
        'fetched_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BsisaVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(BsisaVehicle::class, 'bsisa_vehicle_id');
    }

    /** @return BelongsTo<BsisaQuery, $this> */
    public function bsisaQuery(): BelongsTo
    {
        return $this->belongsTo(BsisaQuery::class);
    }

    /** @return BelongsTo<BsisaFileBlob, $this> */
    public function blob(): BelongsTo
    {
        return $this->belongsTo(BsisaFileBlob::class, 'blob_id');
    }
}
