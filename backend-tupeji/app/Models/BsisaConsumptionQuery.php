<?php

namespace App\Models;

use Database\Factories\BsisaConsumptionQueryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BsisaConsumptionQuery extends Model
{
    /** @use HasFactory<BsisaConsumptionQueryFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'query',
        'tipo_identificador',
        'modalidad',
        'fecha_desde',
        'fecha_hasta',
        'total',
        'status',
        'error_code',
        'duration_ms',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_desde' => 'date:Y-m-d',
            'fecha_hasta' => 'date:Y-m-d',
            'total' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BsisaConsumption, $this> */
    public function consumptions(): HasMany
    {
        return $this->hasMany(BsisaConsumption::class);
    }
}
