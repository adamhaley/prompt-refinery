<?php

namespace Database\Factories;

use App\Enums\CompositeStatus;
use App\Models\Artifact;
use App\Models\Composite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\Feature\Concerns\CreatesTestRuns;

/**
 * @extends Factory<Composite>
 */
class CompositeFactory extends Factory
{
    use CreatesTestRuns;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $testRun = $this->createTestRun();

        return [
            'test_run_id' => $testRun->id,
            'layout_prompt_version_id' => $testRun->prompt_version_id,
            'layout_artifact_id' => Artifact::factory()->create([
                'test_run_id' => $testRun->id,
                'filename' => 'layout.html',
                'mime_type' => 'text/html',
            ]),
            'render_artifact_id' => null,
            'bindings' => [],
            'values' => [],
            'width' => 1200,
            'height' => 630,
            'parent_composite_id' => null,
            'status' => CompositeStatus::Rendered,
            'error_message' => null,
            'created_by' => User::factory(),
        ];
    }

    public function failed(string $errorMessage = 'Render failed.'): static
    {
        return $this->state(fn (): array => [
            'status' => CompositeStatus::Failed,
            'error_message' => $errorMessage,
        ]);
    }
}
