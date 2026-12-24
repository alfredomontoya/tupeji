<?php

namespace Database\Factories;

use App\Models\BsisaQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaQuery>
 */
class BsisaQueryFactory extends Factory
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
            'query' => fake()->bothify('???###'),
            'categoria' => 'todos',
            'tipo_consulta' => 'Placa',
            'total' => 0,
            'status' => 'ok',
            'error_code' => null,
            'duration_ms' => 0,
        ];
    }
}
