<?php

namespace Database\Factories;

use App\Models\Artifact;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Artifact>
 */
class ArtifactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $contents = fake()->sentence();

        return [
            'disk' => 'artifacts',
            'path' => 'test-runs/1/'.Str::uuid().'-output.txt',
            'filename' => 'output.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => strlen($contents),
            'checksum' => hash('sha256', $contents),
            'width' => null,
            'height' => null,
        ];
    }
}
