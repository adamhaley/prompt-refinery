<?php

namespace Tests\Feature\Services;

use App\Actions\StoreArtifactAction;
use App\Adapters\MockAdapterDriver;
use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Contracts\AdapterOutputFile;
use App\Enums\TestRunStatus;
use App\Models\Adapter;
use App\Models\PromptVersion;
use App\Models\User;
use App\Services\AdapterExecutor;
use Database\Factories\AdapterFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class ThrowingAdapterDriver implements AdapterDriverInterface
{
    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        throw new \RuntimeException('Provider unavailable');
    }

    public function validateConfig(Adapter $adapter): bool
    {
        return true;
    }

    public function supportedCapabilities(): array
    {
        return [];
    }
}

class FileOutputAdapterDriver extends ThrowingAdapterDriver
{
    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        return AdapterExecutionResult::success(
            normalizedOutput: 'files',
            renderedRequest: [],
            rawResponse: [],
            latencyMs: 5,
            outputFiles: [
                new AdapterOutputFile('a.png', 'image/png', 'png-bytes'),
                new AdapterOutputFile('b.txt', 'text/plain', 'hello'),
            ],
        );
    }
}

class TextOnlyAdapterDriver extends ThrowingAdapterDriver
{
    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        return AdapterExecutionResult::success('text', [], [], 5);
    }
}

#[CoversClass(AdapterExecutor::class)]
class AdapterExecutorTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(MockAdapterDriver::class, fn () => new MockAdapterDriver(false));
    }

    #[Test]
    public function it_stores_metrics_for_a_mock_run(): void
    {
        $adapter = AdapterFactory::new()->create(['provider' => 'Acme']);
        $run = app(AdapterExecutor::class)->run($adapter, $this->createPromptVersion(), User::factory()->create()->id);

        $this->assertSame(TestRunStatus::Completed, $run->status);
        $this->assertSame($adapter->id, $run->adapter_id);
        $this->assertSame('acme/mock-model', $run->model);
        $this->assertGreaterThan(0, $run->latency_ms);
        $this->assertGreaterThanOrEqual(1, $run->token_usage_input);
        $this->assertGreaterThanOrEqual(1, $run->token_usage_output);
        $this->assertGreaterThan(0, (float) $run->estimated_cost);
    }

    #[Test]
    public function it_stores_a_failed_run_with_null_tokens(): void
    {
        $adapter = AdapterFactory::new()->create(['driver_class' => ThrowingAdapterDriver::class]);
        $run = app(AdapterExecutor::class)->run($adapter, $this->createPromptVersion(), User::factory()->create()->id);

        $this->assertSame(TestRunStatus::Failed, $run->status);
        $this->assertSame('Provider unavailable', $run->error_message);
        $this->assertNull($run->token_usage_input);
        $this->assertNull($run->token_usage_output);
        $this->assertNull($run->estimated_cost);
    }

    #[Test]
    public function it_falls_back_to_the_adapter_config_model_on_failure(): void
    {
        $adapter = AdapterFactory::new()->create([
            'driver_class' => ThrowingAdapterDriver::class,
            'config' => ['model' => 'configured-model'],
        ]);
        $run = app(AdapterExecutor::class)->run($adapter, $this->createPromptVersion(), User::factory()->create()->id);

        $this->assertSame('configured-model', $run->model);
    }

    #[Test]
    public function it_stores_output_files_as_artifacts(): void
    {
        Storage::fake('artifacts');
        $adapter = AdapterFactory::new()->create(['driver_class' => FileOutputAdapterDriver::class]);
        $run = app(AdapterExecutor::class)->run($adapter, $this->createPromptVersion(), User::factory()->create()->id);

        $artifacts = $run->artifacts()->orderBy('filename')->get();
        $this->assertSame(TestRunStatus::Completed, $run->status);
        $this->assertSame(['image/png', 'text/plain'], $artifacts->pluck('mime_type')->all());
        foreach ($artifacts as $artifact) {
            Storage::disk('artifacts')->assertExists($artifact->path);
        }
    }

    #[Test]
    public function it_stores_no_artifacts_for_a_text_only_result(): void
    {
        Storage::fake('artifacts');
        $adapter = AdapterFactory::new()->create(['driver_class' => TextOnlyAdapterDriver::class]);
        $run = app(AdapterExecutor::class)->run($adapter, $this->createPromptVersion(), User::factory()->create()->id);

        $this->assertSame(TestRunStatus::Completed, $run->status);
        $this->assertSame(0, $run->artifacts()->count());
    }

    #[Test]
    public function it_fails_the_run_when_storing_an_output_file_throws(): void
    {
        $this->app->bind(StoreArtifactAction::class, fn () => new class extends StoreArtifactAction
        {
            public function __invoke(\App\Models\TestRun $testRun, string $filename, string $mimeType, string $contents): \App\Models\Artifact
            {
                throw new \RuntimeException('Disk full');
            }
        });
        $adapter = AdapterFactory::new()->create(['driver_class' => FileOutputAdapterDriver::class]);
        $run = app(AdapterExecutor::class)->run($adapter, $this->createPromptVersion(), User::factory()->create()->id);

        $this->assertSame(TestRunStatus::Failed, $run->status);
        $this->assertSame('Disk full', $run->error_message);
    }

    #[Test]
    public function it_runs_a_batch_sharing_a_batch_id(): void
    {
        $adapter = AdapterFactory::new()->create();
        $runs = app(AdapterExecutor::class)->runBatch($adapter, $this->createPromptVersion(), User::factory()->create()->id, 3);

        $this->assertCount(3, $runs);
        $this->assertSame([1, 2, 3], $runs->pluck('variant_index')->all());
        $this->assertCount(1, $runs->pluck('batch_id')->unique());
        $this->assertNotNull($runs->first()->batch_id);
    }

    #[Test]
    public function it_clamps_batch_variants_to_the_configured_range(): void
    {
        config(['refinery.max_batch_variants' => 4]);
        $adapter = AdapterFactory::new()->create();
        $version = $this->createPromptVersion();
        $userId = User::factory()->create()->id;

        $this->assertCount(4, app(AdapterExecutor::class)->runBatch($adapter, $version, $userId, 99));
        $this->assertCount(1, app(AdapterExecutor::class)->runBatch($adapter, $version, $userId, 0));
    }

    #[Test]
    public function it_keeps_running_variants_when_one_fails(): void
    {
        $this->app->bind(MockAdapterDriver::class, fn () => new class(false) extends MockAdapterDriver
        {
            public static int $calls = 0;

            public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
            {
                if (++self::$calls === 2) {
                    throw new \RuntimeException('Boom');
                }

                return parent::execute($adapter, $version);
            }
        });
        $adapter = AdapterFactory::new()->create();
        $runs = app(AdapterExecutor::class)->runBatch($adapter, $this->createPromptVersion(), User::factory()->create()->id, 3);

        $this->assertSame(
            [TestRunStatus::Completed, TestRunStatus::Failed, TestRunStatus::Completed],
            $runs->pluck('status')->all(),
        );
    }

    #[Test]
    public function it_leaves_batch_fields_null_for_a_single_run(): void
    {
        $run = app(AdapterExecutor::class)->run(AdapterFactory::new()->create(), $this->createPromptVersion(), User::factory()->create()->id);

        $this->assertNull($run->batch_id);
        $this->assertNull($run->variant_index);
    }

    #[Test]
    public function it_records_the_style_spec_version_id_on_the_run(): void
    {
        $spec = $this->createPromptVersion();
        $version = $this->createPromptVersion();
        $version->update(['style_spec_version_id' => $spec->id]);

        $run = app(AdapterExecutor::class)->run(AdapterFactory::new()->create(), $version->fresh(), User::factory()->create()->id);

        $this->assertSame($spec->id, $run->style_spec_version_id);
        $this->assertTrue($run->styleSpecVersion->is($spec));
    }

    #[Test]
    public function it_runs_with_a_replacement_user_prompt_without_saving_it(): void
    {
        $version = $this->createPromptVersion();
        $original = $version->user_prompt_template;

        $executor = app(AdapterExecutor::class);
        $run = $executor->perform($executor->createRun(AdapterFactory::new()->create(), $version, User::factory()->create()->id), 'Draw a card');

        $this->assertSame(TestRunStatus::Completed, $run->status);
        $this->assertSame($version->id, $run->prompt_version_id);
        $this->assertSame($version->prompt_id, $run->prompt_id);
        $this->assertSame('Draw a card', collect($run->rendered_request['messages'])->firstWhere('role', 'user')['content']);
        $this->assertSame($original, $version->user_prompt_template);
        $this->assertSame($original, $version->fresh()->user_prompt_template);
        $this->assertSame(1, PromptVersion::query()->where('prompt_id', $version->prompt_id)->count());
    }
}
