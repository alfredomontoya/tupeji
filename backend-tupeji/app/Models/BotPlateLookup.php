<?php

namespace App\Models;

use Database\Factories\BotPlateLookupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotPlateLookup extends Model
{
    /** @use HasFactory<BotPlateLookupFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'identificador',
        'tipo',
        'ruat_status',
        'ruat_error_code',
        'ruat_vehicle_id',
        'ruat_total',
        'bsisa_status',
        'bsisa_error_code',
        'bsisa_query_id',
        'bsisa_total',
        'diprove_status',
        'diprove_error_code',
        'diprove_lookup_id',
        'diprove_total',
        'duration_ms',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ruat_total' => 'integer',
            'bsisa_total' => 'integer',
            'diprove_total' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function ruatVehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'ruat_vehicle_id');
    }

    /** @return BelongsTo<BsisaQuery, $this> */
    public function bsisaQuery(): BelongsTo
    {
        return $this->belongsTo(BsisaQuery::class, 'bsisa_query_id');
    }
}
