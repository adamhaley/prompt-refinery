<?php

namespace Database\Factories;

use App\Enums\PrimitiveStatus;
use App\Models\Artifact;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\Feature\Concerns\CreatesTestRuns;

/**
 * @extends Factory<Primitive>
 */
class PrimitiveFactory extends Factory
{
    use CreatesTestRuns;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $testRun = $this->createTestRun();

        return [
            'primitive_type_id' => PrimitiveType::factory(),
            'name' => fake()->words(2, true),
            'source_artifact_id' => Artifact::factory()->create(['test_run_id' => $testRun->id]),
            'artifact_id' => Artifact::factory()->create(['test_run_id' => $testRun->id]),
            'test_run_id' => $testRun->id,
            'prompt_version_id' => $testRun->prompt_version_id,
            'adapter_id' => $testRun->adapter_id,
            'tags' => [],
            'post_processing_applied' => [],
            'status' => PrimitiveStatus::Active,
            'promoted_by' => User::factory(),
            'retired_at' => null,
        ];
    }

    public function retired(): static
    {
        return $this->state(fn (): array => [
            'status' => PrimitiveStatus::Retired,
            'retired_at' => now(),
        ]);
    }
}
