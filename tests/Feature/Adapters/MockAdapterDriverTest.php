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

    /**
     * @return iterable<string, array{AdapterCategory, list<string>, list<string>}>
     */
    public static function fileCategories(): iterable
    {
        yield 'chat' => [AdapterCategory::Chat, [], []];
        yield 'video' => [AdapterCategory::Video, [], []];
        yield 'image' => [AdapterCategory::Image, ['mock-image.png', 'mock-image.svg'], ['image/png', 'image/svg+xml']];
        yield 'coding' => [AdapterCategory::Coding, ['mock-output.svg', 'index.html'], ['image/svg+xml', 'text/html']];
    }

    /**
     * @param  list<string>  $filenames
     * @param  list<string>  $mimeTypes
     */
    #[Test]
    #[DataProvider('fileCategories')]
    public function it_returns_output_files_per_category(AdapterCategory $category, array $filenames, array $mimeTypes): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['category' => $category]);
        $result = (new MockAdapterDriver(false))->execute($adapter, $this->createPromptVersion());

        $this->assertCount(count($filenames), $result->outputFiles);
        $this->assertSame($filenames, array_map(fn ($file) => $file->filename, $result->outputFiles));
        $this->assertSame($mimeTypes, array_map(fn ($file) => $file->mimeType, $result->outputFiles));

        foreach ($result->outputFiles as $file) {
            if ($file->mimeType === 'image/png') {
                $this->assertNotFalse(getimagesizefromstring($file->contents));
            }

            if ($file->mimeType === 'image/svg+xml') {
                $this->assertNotFalse(simplexml_load_string($file->contents));
            }
        }
    }

    /**
     * @return iterable<string, array{AdapterCategory}>
     */
    public static function titledCategories(): iterable
    {
        yield 'image' => [AdapterCategory::Image];
        yield 'coding' => [AdapterCategory::Coding];
    }

    #[Test]
    #[DataProvider('titledCategories')]
    public function it_escapes_the_version_title_in_output_files(AdapterCategory $category): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['category' => $category]);
        $version = $this->createPromptVersion();
        $version->title = '<script>alert(1)</script>';
        $result = (new MockAdapterDriver(false))->execute($adapter, $version);

        $titled = array_filter($result->outputFiles, fn ($file) => in_array($file->filename, ['mock-image.svg', 'index.html'], true));

        $this->assertCount(1, $titled);

        foreach ($titled as $file) {
            $this->assertStringNotContainsString('<script>', $file->contents);
            $this->assertStringContainsString('&lt;script&gt;', $file->contents);
        }
    }

    #[Test]
    public function it_injects_the_style_spec_into_the_rendered_request(): void
    {
        $spec = $this->createPromptVersion();
        $spec->update(['system_prompt' => 'Use warm tones.']);
        $version = $this->createPromptVersion();
        $version->update(['style_spec_version_id' => $spec->id]);

        $adapter = \Database\Factories\AdapterFactory::new()->create(['supports_system_prompt' => true]);
        $result = (new MockAdapterDriver(false))->execute($adapter, $version->fresh());

        $this->assertSame($spec->id, $result->renderedRequest['style_spec_version_id']);
        $system = $result->renderedRequest['messages'][0]['content'];
        $this->assertStringContainsString('You are a helpful assistant.', $system);
        $this->assertStringContainsString('Style spec: Test Prompt (main v1)', $system);
        $this->assertStringContainsString('Use warm tones.', $system);
    }

    #[Test]
    public function its_coding_layout_includes_the_listed_slot_tokens_and_headline(): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['category' => AdapterCategory::Coding]);
        $version = $this->createPromptVersion();
        $version->user_prompt_template = "Card {{headline}} with {{icon}}.\n\nPrimitive slots: write each literal token below exactly where that primitive goes.\n- {{icon}} (SVG icon)\n- {{logo}} (Logo)";

        $result = (new MockAdapterDriver(false))->execute($adapter, $version);
        $html = collect($result->outputFiles)->firstWhere('filename', 'index.html')->contents;

        $this->assertStringContainsString('{{icon}}', $html);
        $this->assertStringContainsString('{{logo}}', $html);
        $this->assertStringContainsString('{{headline}}', $html);
    }

    #[Test]
    public function its_coding_layout_has_no_tokens_without_slots_or_headline(): void
    {
        $adapter = \Database\Factories\AdapterFactory::new()->create(['category' => AdapterCategory::Coding]);
        $version = $this->createPromptVersion();
        $version->user_prompt_template = 'Mention {{other}} but list nothing.';

        $result = (new MockAdapterDriver(false))->execute($adapter, $version);
        $html = collect($result->outputFiles)->firstWhere('filename', 'index.html')->contents;

        $this->assertStringNotContainsString('{{', $html);
    }
}
