<?php

namespace Tests\Feature\Concerns;

use App\EventSourcing\Aggregates\PromptAggregate;
use App\Models\Adapter;
use App\Models\Prompt;
use App\Models\PromptVersion;
use App\Models\TestRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait CreatesTestRuns
{
    protected function createPromptVersion(): PromptVersion
    {
        config(['queue.default' => 'sync']);

        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(
            name: 'Test Prompt',
            slug: 'test-prompt-'.Str::lower(Str::random(8)),
            summary: 'A prompt used in tests.',
            categories: ['chat'],
            createdBy: User::factory()->create()->id,
            title: 'Test Prompt v1',
            systemPrompt: 'You are a helpful assistant.',
            userPromptTemplate: '{{message}}',
            notes: 'Initial version.',
        )->persist());

        return Prompt::findOrFail($id)->currentVersion;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createTestRun(array $attributes = []): TestRun
    {
        $version = $this->createPromptVersion();

        return TestRun::create(array_merge([
            'prompt_id' => $version->prompt_id,
            'prompt_version_id' => $version->id,
            'adapter_id' => Adapter::factory()->create()->id,
            'initiated_by' => User::factory()->create()->id,
        ], $attributes));
    }
}
