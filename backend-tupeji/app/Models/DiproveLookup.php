<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiproveLookup extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'identificador',
        'source',
        'status',
        'error_code',
        'message',
        'duration_ms',
        'fetched_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }

    /** @return HasMany<DiproveRecord, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(DiproveRecord::class);
    }
}
