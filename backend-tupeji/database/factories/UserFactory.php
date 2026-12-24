<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nombres' => fake()->name(),
            'ci' => fake()->unique()->numerify('#######-##'),
            'fecha_nacimiento' => fake()->date('Y-m-d', '1995-01-01'),
            'direccion' => fake()->streetAddress(),
            'telefono' => fake()->numerify('7#######'),
            'username' => fake()->unique()->userName(),
            'password' => 'Policia123',
            'estado' => 'aprobado',
            'rol' => 'ciudadano',
            'device_id' => null,
        ];
    }

    public function pendiente(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'pendiente',
            'username' => null,
            'password' => null,
            'approved_at' => null,
        ]);
    }

    public function rechazado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'rechazado',
            'motivo_rechazo' => 'Documentación incompleta',
            'approved_at' => null,
        ]);
    }
}
