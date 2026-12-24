<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'placa' => fake()->unique()->bothify('####-???'),
            'nro_poliza' => fake()->unique()->numerify('POL-######'),
            'clase' => fake()->randomElement(['Automóvil', 'Vagoneta', 'Camioneta']),
            'marca' => fake()->randomElement(['Toyota', 'Honda', 'Ford', 'Chevrolet', 'Nissan', 'Mazda']),
            'tipo' => fake()->randomElement(['Sedán', 'SIDEKICK', 'Coupé']),
            'anio' => fake()->numberBetween(2010, 2024),
            'modelo' => fake()->randomElement(['Corolla', 'Civic', 'F-150', 'Aveo', 'Sentra', 'CX-5']),
            'numero_motor' => fake()->bothify('???#######'),
            'numero_chasis' => fake()->bothify('???############'),
            'cilindrada' => fake()->randomElement(['1000', '1600', '2000']),
            'traccion' => '(SIMPLE)',
            'numero_puertas' => fake()->numberBetween(2, 5),
            'color' => fake()->safeColorName(),
            'combustible' => 'GASOLINA',
            'propietario_ci' => fake()->numerify('#######-##'),
            'propietario_nombre' => fake()->name(),
            'procedencia' => 'BOLIVIA',
            'pais' => 'BOLIVIA',
            'radicatoria' => 'SANTA CRUZ DE LA SIERRA',
            'servicio' => 'PARTICULAR',
            'observaciones' => 'No existen observaciones para el vehículo al '.now()->format('d/m/Y H:i:s'),
            'estado_poliza' => fake()->randomElement(['vigente', 'vencida', 'suspendida']),
            'aseguradora' => fake()->randomElement([
                'Seguros Atlántico',
                'Aseguradora Nacional',
                'Protege Solidaria',
            ]),
            'fecha_vencimiento' => fake()->date('Y-m-d', '+1 year'),
        ];
    }
}
