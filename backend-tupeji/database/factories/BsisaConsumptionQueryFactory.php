<?php

namespace Database\Factories;

use App\Models\BsisaConsumptionQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaConsumptionQuery>
 */
class BsisaConsumptionQueryFactory extends Factory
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
            'tipo_identificador' => 'placa',
            'modalidad' => 'rango',
            'fecha_desde' => fake()->date(),
            'fecha_hasta' => fake()->date(),
            'total' => 0,
            'status' => 'ok',
            'error_code' => null,
            'duration_ms' => 0,
        ];
    }
}
