<?php

namespace Database\Factories;

use App\Models\BsisaQuery;
use App\Models\BsisaQueryResult;
use App\Models\BsisaVehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaQueryResult>
 */
class BsisaQueryResultFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bsisa_query_id' => BsisaQuery::factory(),
            'bsisa_vehicle_id' => BsisaVehicle::factory(),
            'position' => 0,
            'raw_snapshot' => [],
        ];
    }
}
