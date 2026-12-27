<?php

namespace Tests\Feature\Adapters;

use App\Adapters\MockAdapterDriver;
use App\Enums\AdapterCategory;
use App\Enums\TestRunStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(MockAdapterDriver::class)]
class MockAdapterDriverTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{AdapterCategory, float, float}>
     */
    public static function categories(): iterable
    {
        yield 'chat' => [AdapterCategory::Chat, 3.0, 0.0];
        yield 'coding' => [AdapterCategory::Coding, 3.0, 0.0];
        yield 'image' => [AdapterCategory::Image, 3.0, 0.04];
        yield 'video' => [AdapterCategory::Video, 0.0, 0.50];
    }

    #[Test]
    #[DataProvider('categories')]
    public function it_reports_metrics_per_category(AdapterCategory $category, float $inputPrice, float $flat): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['category' => $category]);
        $result = (new MockAdapterDriver(false))->execute($adapter, $this->createPromptVersion());

        $this->assertSame(TestRunStatus::Completed, $result->status);
        $this->assertGreaterThanOrEqual(1, $result->tokenUsageInput);
        $this->assertGreaterThanOrEqual(1, $result->tokenUsageOutput);
        $this->assertGreaterThan(0, $result->latencyMs);

        $outputPrice = $inputPrice === 0.0 ? 0.0 : 15.0;
        $expected = round($flat + $result->tokenUsageInput * $inputPrice / 1e6 + $result->tokenUsageOutput * $outputPrice / 1e6, 6);
        $this->assertEqualsWithDelta($expected, $result->estimatedCost, 0.0000001);
    }

    #[Test]
    public function it_names_the_model_after_the_provider_by_default(): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['provider' => 'OpenAI']);
        $result = (new MockAdapterDriver(false))->execute($adapter, $this->createPromptVersion());

        $this->assertSame('openai/mock-model', $result->model);
        $this->assertSame('openai/mock-model', $result->rawResponse['model']);
        $this->assertSame('openai/mock-model', $result->renderedRequest['model']);
    }

    #[Test]
    public function it_uses_the_configured_model(): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['config' => ['model' => 'gpt-test']]);
        $result = (new MockAdapterDriver(false))->execute($adapter, $this->createPromptVersion());

        $this->assertSame('gpt-test', $result->model);
        $this->assertSame('gpt-test', $result->rawResponse['model']);
        $this->assertSame('gpt-test', $result->renderedRequest['model']);
    }
}
