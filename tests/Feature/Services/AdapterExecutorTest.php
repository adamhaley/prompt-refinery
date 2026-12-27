<?php

namespace Tests\Feature\Services;

use App\Adapters\MockAdapterDriver;
use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Enums\TestRunStatus;
use App\Models\Adapter;
use App\Models\PromptVersion;
use App\Models\User;
use App\Services\AdapterExecutor;
use Database\Factories\AdapterFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
