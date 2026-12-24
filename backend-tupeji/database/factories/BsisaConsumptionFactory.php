<?php

namespace Database\Factories;

use App\Models\BsisaConsumption;
use App\Models\BsisaConsumptionQuery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaConsumption>
 */
class BsisaConsumptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bsisa_consumption_query_id' => BsisaConsumptionQuery::factory(),
            'position' => fake()->numberBetween(0, 20),
            'eeess' => fake()->company(),
            'nit_estacion' => fake()->numerify('#########'),
            'departamento' => 'SANTA CRUZ',
            'producto' => 'GASOLINA ESPECIAL',
            'razon_social' => fake()->name(),
            'nit_consumidor' => fake()->numerify('#######'),
            'factura' => fake()->numerify('######'),
            'nro_autorizacion' => fake()->numerify('############'),
            'codigo_control' => fake()->bothify('??-?-??-??-??'),
            'cantidad' => fake()->randomFloat(2, 1, 50),
            'monto_bs' => fake()->randomFloat(2, 5, 200),
            'fecha_venta' => fake()->dateTime(),
            'placa' => fake()->bothify('???###'),
            'raw_snapshot' => [],
        ];
    }
}
