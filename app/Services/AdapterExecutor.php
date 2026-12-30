<?php

namespace App\Services;

use App\Actions\StoreArtifactAction;
use App\Adapters\MockAdapterDriver;
use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Enums\TestRunStatus;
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
        return $this->execute($adapter, $version, $initiatedBy);
    }

    /**
     * Run the version with its user prompt template replaced, without saving
     * the change. The test run still records the real version.
     */
    public function runWithUserPrompt(
        Adapter $adapter,
        PromptVersion $version,
        string $userPrompt,
        int $initiatedBy,
    ): TestRun {
        $promptedVersion = $version->replicate();
        $promptedVersion->id = $version->id;
        $promptedVersion->user_prompt_template = $userPrompt;

        return $this->execute($adapter, $version, $initiatedBy, driverVersion: $promptedVersion);
    }

    /**
     * Run several variants of the same version and adapter as one batch.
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
        $runs = new Collection;

        for ($index = 1; $index <= $variants; $index++) {
            try {
                $runs->push($this->execute($adapter, $version, $initiatedBy, [
                    'batch_id' => $batchId,
                    'variant_index' => $index,
                ]));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $runs;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function execute(
        Adapter $adapter,
        PromptVersion $version,
        int $initiatedBy,
        array $attributes = [],
        ?PromptVersion $driverVersion = null,
    ): TestRun {
        $testRun = TestRun::create([
            ...$attributes,
            'prompt_id' => $version->prompt_id,
            'prompt_version_id' => $version->id,
            'adapter_id' => $adapter->id,
            'style_spec_version_id' => $version->style_spec_version_id,
            'initiated_by' => $initiatedBy,
            'status' => TestRunStatus::Running,
        ]);

        try {
            $driver = $this->resolveDriver($adapter);
            $result = $driver->execute($adapter, $driverVersion ?? $version);
            $this->applyResult($testRun, $result, $adapter);
            $this->storeOutputFiles($testRun, $result);
        } catch (\Throwable $e) {
            $this->applyResult($testRun, AdapterExecutionResult::failure(
                errorMessage: $e->getMessage(),
            ), $adapter);
        }

        return $testRun->fresh();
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
