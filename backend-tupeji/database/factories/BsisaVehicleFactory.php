<?php

namespace Database\Factories;

use App\Models\BsisaVehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaVehicle>
 */
class BsisaVehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'external_key' => fake()->unique()->uuid(),
            'placa' => fake()->bothify('???###'),
            'barcode' => fake()->numerify('###########'),
            'copia_placa' => '0',
            'lugar_registro' => fake()->city(),
            'fecha_registro' => fake()->date(),
            'mensaje' => fake()->sentence(),
            'raw_data' => [],
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
