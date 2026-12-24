<?php

namespace Database\Factories;

use App\Models\AuthToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AuthToken>
 */
class AuthTokenFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token' => Str::random(64),
            'device_id' => fake()->uuid(),
            'expires_at' => now()->addDay(),
        ];
    }
}
