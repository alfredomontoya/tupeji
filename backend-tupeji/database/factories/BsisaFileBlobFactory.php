<?php

namespace Database\Factories;

use App\Models\BsisaFileBlob;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BsisaFileBlob>
 */
class BsisaFileBlobFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $content = "%PDF-1.4\n% fake blob\n";

        return [
            'sha256' => hash('sha256', fake()->unique()->uuid()),
            'content' => $content,
            'content_type' => 'application/pdf',
            'byte_size' => strlen($content),
        ];
    }
}
