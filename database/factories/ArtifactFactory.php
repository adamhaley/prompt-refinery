<?php

namespace Database\Factories;

use App\Enums\ArtifactReviewStatus;
use App\Models\Artifact;
use App\Models\User;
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

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'review_status' => ArtifactReviewStatus::Approved,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'review_status' => ArtifactReviewStatus::Rejected,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }
}
