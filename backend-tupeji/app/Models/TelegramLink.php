<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramLink extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'chat_id',
        'telegram_username',
        'status',
        'linked_at',
        'last_seen_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'telegram_user_id' => 'integer',
            'chat_id' => 'integer',
            'linked_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActiveForApprovedUser(): bool
    {
        return $this->status === 'active' && $this->user !== null && $this->user->estado === 'aprobado';
    }
}
