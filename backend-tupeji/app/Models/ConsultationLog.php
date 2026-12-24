<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationLog extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'username',
        'aplicacion',
        'dato_consultado',
        'comando',
        'estatus',
        'fecha_hora',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
