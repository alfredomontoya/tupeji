<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotSetting extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    /** @var list<string> */
    protected $hidden = [
        'value',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }

    public static function getValue(string $key): ?string
    {
        return static::query()->where('key', $key)->first()?->value;
    }

    public static function setValue(string $key, ?string $value, ?int $updatedBy = null): void
    {
        if ($value === null || $value === '') {
            static::query()->where('key', $key)->delete();

            return;
        }

        static::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'updated_by' => $updatedBy,
            ],
        );
    }
}
