<?php

namespace Database\Factories;

use App\Models\BotPlateLookup;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BotPlateLookup>
 */
class BotPlateLookupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'telegram_user_id' => fake()->unique()->numberBetween(100000, 999999),
            'identificador' => fake()->bothify('???###'),
            'tipo' => 'PTA',
            'ruat_status' => 'ok',
            'ruat_error_code' => null,
            'ruat_total' => 1,
            'bsisa_status' => 'ok',
            'bsisa_error_code' => null,
            'bsisa_total' => 1,
            'duration_ms' => 0,
        ];
    }
}
