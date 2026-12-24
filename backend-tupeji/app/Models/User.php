<?php

namespace App\Models;

use App\TextNormalizer;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'nombres',
        'grado',
        'ci',
        'fecha_nacimiento',
        'direccion',
        'telefono',
        'username',
        'password',
        'estado',
        'rol',
        'device_id',
        'motivo_rechazo',
        'approved_at',
        'search_blob',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'approved_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $user->search_blob = TextNormalizer::normalize(implode(' ', [
                $user->nombres,
                $user->ci,
                $user->username,
            ]));
        });
    }

    /** @return HasMany<AuthToken> */
    public function tokens(): HasMany
    {
        return $this->hasMany(AuthToken::class);
    }

    /** @return HasMany<TelegramLink> */
    public function telegramLinks(): HasMany
    {
        return $this->hasMany(TelegramLink::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** @return list<string> */
    public function roleSlugs(): array
    {
        return $this->roles()->pluck('slug')->all();
    }

    public function isAdmin(): bool
    {
        return $this->roles()->where('slug', 'admin')->exists();
    }

    public function hasRole(string $slug): bool
    {
        if ($slug === 'admin') {
            return $this->isAdmin();
        }

        return $this->roles()->where('slug', $slug)->exists();
    }

    /** @param list<string> $slugs */
    public function hasAnyRole(array $slugs): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->roles()->whereIn('slug', $slugs)->exists();
    }
}
