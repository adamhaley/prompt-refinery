<?php

namespace Database\Seeders;

use App\Adapters\MockAdapterDriver;
use App\Models\Adapter;
use App\Models\Prompt;
use App\Models\User;
use App\Services\AdapterExecutor;
use Illuminate\Database\Seeder;

class TestRunSeeder extends Seeder
{
    /**
     * Prompt slug => adapter slugs to run it on.
     *
     * @var array<string, list<string>>
     */
    private const RUNS = [
        'image-alt-text-generator' => ['mock-image-generator'],
        'code-review-assistant' => ['openai-o3', 'deepseek-r1'],
    ];

    public function run(AdapterExecutor $executor): void
    {
        $user = User::query()->where('email', 'test@example.com')->first()
            ?? User::query()->orderBy('id')->first();

        if (! $user) {
            return;
        }

        app()->bind(MockAdapterDriver::class, fn (): MockAdapterDriver => new MockAdapterDriver(simulateDelay: false));

        foreach (self::RUNS as $promptSlug => $adapterSlugs) {
            $prompt = Prompt::with('currentVersion')->where('slug', $promptSlug)->first();

            if (! $prompt || ! $prompt->currentVersion || $prompt->testRuns()->exists()) {
                continue;
            }

            foreach (Adapter::whereIn('slug', $adapterSlugs)->get() as $adapter) {
                $executor->run(adapter: $adapter, version: $prompt->currentVersion, initiatedBy: $user->id);
            }
        }
    }
}
