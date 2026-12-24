<?php

namespace Database\Factories;

use App\Models\BsisaFile;
use App\Models\BsisaFileBlob;
use App\Models\BsisaQuery;
use App\Models\BsisaVehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaFile>
 */
class BsisaFileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bsisa_vehicle_id' => BsisaVehicle::factory(),
            'bsisa_query_id' => BsisaQuery::factory(),
            'blob_id' => BsisaFileBlob::factory(),
            'kind' => 'imagen',
            'access_token' => fake()->unique()->uuid(),
            'file_name' => fake()->word().'.jpg',
            'position' => 0,
            'fetched_at' => now(),
        ];
    }
}
