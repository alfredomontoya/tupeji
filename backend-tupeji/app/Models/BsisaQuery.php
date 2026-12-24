<?php

namespace App\Models;

use Database\Factories\BsisaQueryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BsisaQuery extends Model
{
    /** @use HasFactory<BsisaQueryFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'query',
        'categoria',
        'tipo_consulta',
        'total',
        'status',
        'error_code',
        'duration_ms',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
