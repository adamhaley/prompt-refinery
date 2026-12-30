<?php

namespace App\Services;

use App\Actions\StoreArtifactAction;
use App\Adapters\MockAdapterDriver;
use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Enums\TestRunStatus;
use App\Jobs\ExecuteTestRunJob;
use App\Models\Adapter;
use App\Models\PromptVersion;
use App\Models\TestRun;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AdapterExecutor
{
    public function run(
        Adapter $adapter,
        PromptVersion $version,
        int $initiatedBy,
    ): TestRun {
        return $this->perform($this->createRun($adapter, $version, $initiatedBy));
    }

    /**
     * Queue several variants of the same version and adapter as one batch.
     *
     * @return Collection<int, TestRun>
     */
    public function runBatch(
        Adapter $adapter,
        PromptVersion $version,
        int $initiatedBy,
        int $variants,
    ): Collection {
        $variants = max(1, min($variants, (int) config('refinery.max_batch_variants')));
        $batchId = (string) Str::uuid();

        $runs = Collection::range(1, $variants)->map(fn (int $index): TestRun => $this->createRun(
            $adapter,
            $version,
            $initiatedBy,
            ['batch_id' => $batchId, 'variant_index' => $index],
        ));

        return $runs
            ->each(fn (TestRun $run) => ExecuteTestRunJob::dispatch($run))
            ->map(fn (TestRun $run): TestRun => $run->refresh());
    }

    /**
     * Record a run without starting it.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createRun(
        Adapter $adapter,
        PromptVersion $version,
        int $initiatedBy,
        array $attributes = [],
    ): TestRun {
        return TestRun::create([
            ...$attributes,
            'prompt_id' => $version->prompt_id,
            'prompt_version_id' => $version->id,
            'adapter_id' => $adapter->id,
            'style_spec_version_id' => $version->style_spec_version_id,
            'initiated_by' => $initiatedBy,
            'status' => TestRunStatus::Pending,
        ]);
    }

    /**
     * Send a pending run to its adapter, once: a run that already started is left alone. A
     * replacement user prompt is used for this call only; the version keeps its own.
     */
    public function perform(TestRun $testRun, ?string $userPrompt = null): TestRun
    {
        $claimed = TestRun::query()
            ->whereKey($testRun->id)
            ->where('status', TestRunStatus::Pending)
            ->update(['status' => TestRunStatus::Running]);

        $testRun->refresh();

        if ($claimed === 0) {
            return $testRun;
        }

        $adapter = $testRun->adapter;
        $version = $testRun->promptVersion;

        if ($userPrompt !== null) {
            $version = $version->replicate();
            $version->id = $testRun->prompt_version_id;
            $version->user_prompt_template = $userPrompt;
        }

        try {
            $result = $this->resolveDriver($adapter)->execute($adapter, $version);
            // Files first, so they're there once the run shows as completed.
            $this->storeOutputFiles($testRun, $result);
            $this->applyResult($testRun, $result, $adapter);
        } catch (\Throwable $e) {
            $this->applyResult($testRun, AdapterExecutionResult::failure(
                errorMessage: $e->getMessage(),
            ), $adapter);
        }

        return $testRun->refresh();
    }

    private function resolveDriver(Adapter $adapter): AdapterDriverInterface
    {
        if ($adapter->driver_class && class_exists($adapter->driver_class)) {
            $driver = app($adapter->driver_class);

            if ($driver instanceof AdapterDriverInterface) {
                return $driver;
            }
        }

        return app(MockAdapterDriver::class);
    }

    private function storeOutputFiles(TestRun $testRun, AdapterExecutionResult $result): void
    {
        $storeArtifact = app(StoreArtifactAction::class);

        foreach ($result->outputFiles as $file) {
            $storeArtifact($testRun, $file->filename, $file->mimeType, $file->contents);
        }
    }

    private function applyResult(TestRun $testRun, AdapterExecutionResult $result, Adapter $adapter): void
    {
        $testRun->update([
            'status' => $result->status,
            'model' => $result->model ?? $adapter->config['model'] ?? null,
            'normalized_output' => $result->normalizedOutput,
            'rendered_request' => $result->renderedRequest,
            'raw_response' => $result->rawResponse,
            'latency_ms' => $result->latencyMs,
            'token_usage_input' => $result->tokenUsageInput,
            'token_usage_output' => $result->tokenUsageOutput,
            'estimated_cost' => $result->estimatedCost,
            'error_message' => $result->errorMessage,
        ]);
    }
}
