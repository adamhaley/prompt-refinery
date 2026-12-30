<?php

namespace Tests\Feature\Adapters;

use App\Adapters\AnthropicDriver;
use App\Enums\TestRunStatus;
use App\Models\Adapter;
use App\Models\PromptReferenceImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(AnthropicDriver::class)]
class AnthropicDriverTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.anthropic.key' => 'test-key']);
    }

    private function adapter(array $attributes = []): Adapter
    {
        return Adapter::factory()->create(array_merge([
            'provider' => 'Anthropic',
            'config' => ['model' => 'claude-sonnet-4-6', 'max_tokens' => 1000],
            'supports_images' => true,
        ], $attributes));
    }

    private function fakeResponse(string $text, array $extra = []): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(array_merge([
            'id' => 'msg_1',
            'model' => 'claude-sonnet-4-6',
            'content' => [['type' => 'text', 'text' => $text]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 2000],
        ], $extra))]);
    }

    #[Test]
    public function it_sends_the_expected_request_with_style_spec_and_images(): void
    {
        Storage::fake('artifacts');
        $this->fakeResponse('Hello');

        $spec = $this->createPromptVersion();
        $spec->update(['system_prompt' => 'SPEC SYSTEM TEXT']);
        $version = $this->createPromptVersion();
        $version->update(['style_spec_version_id' => $spec->id, 'developer_prompt' => 'DEV PROMPT']);

        $files = ['a.png' => 'image/png', 'b.jpg' => 'image/jpeg', 'c.webp' => 'image/webp', 'd.gif' => 'image/gif'];
        foreach ($files as $name => $mime) {
            Storage::disk('artifacts')->put("refs/{$name}", "bytes-{$name}");
            PromptReferenceImage::factory()->create([
                'prompt_version_id' => $spec->id,
                'path' => "refs/{$name}",
                'filename' => $name,
                'mime_type' => $mime,
            ]);
        }

        $result = (new AnthropicDriver)->execute($this->adapter(), $version->fresh());

        $this->assertSame(TestRunStatus::Completed, $result->status);

        Http::assertSent(function (Request $request) use ($version) {
            $body = $request->data();
            $content = $body['messages'][0]['content'];

            return $request->url() === 'https://api.anthropic.com/v1/messages'
                && $request->header('x-api-key') === ['test-key']
                && $request->header('anthropic-version') === ['2023-06-01']
                && $body['model'] === 'claude-sonnet-4-6'
                && $body['max_tokens'] === 1000
                && str_contains($body['system'], 'SPEC SYSTEM TEXT')
                && str_ends_with($body['system'], 'DEV PROMPT')
                && $body['messages'][0]['role'] === 'user'
                && count($content) === 4
                && $content[0]['source']['media_type'] === 'image/png'
                && $content[0]['source']['data'] === base64_encode('bytes-a.png')
                && $content[2]['source']['media_type'] === 'image/webp'
                && $content[3] === ['type' => 'text', 'text' => $version->user_prompt_template];
        });

        $this->assertStringNotContainsString('test-key', json_encode($result->renderedRequest));
    }

    #[Test]
    public function it_omits_images_when_the_adapter_does_not_support_them(): void
    {
        Storage::fake('artifacts');
        $this->fakeResponse('Hello');

        $spec = $this->createPromptVersion();
        $version = $this->createPromptVersion();
        $version->update(['style_spec_version_id' => $spec->id]);
        Storage::disk('artifacts')->put('refs/a.png', 'x');
        PromptReferenceImage::factory()->create(['prompt_version_id' => $spec->id, 'path' => 'refs/a.png']);

        (new AnthropicDriver)->execute($this->adapter(['supports_images' => false]), $version->fresh());

        Http::assertSent(fn (Request $request) => count($request->data()['messages'][0]['content']) === 1);
    }

    #[Test]
    public function it_defaults_max_tokens(): void
    {
        $this->fakeResponse('Hello');

        (new AnthropicDriver)->execute($this->adapter(['config' => ['model' => 'claude-sonnet-4-6']]), $this->createPromptVersion());

        Http::assertSent(fn (Request $request) => $request->data()['max_tokens'] === 4096);
    }

    #[Test]
    public function it_parses_metrics_cost_and_html_and_svg_files(): void
    {
        $text = "Here:\n```html\n<!DOCTYPE html><p>Hi</p>\n```\n```svg\n<svg><circle/></svg>\n```";
        $this->fakeResponse($text);

        $result = (new AnthropicDriver)->execute($this->adapter(), $this->createPromptVersion());

        $this->assertSame($text, $result->normalizedOutput);
        $this->assertSame(1000, $result->tokenUsageInput);
        $this->assertSame(2000, $result->tokenUsageOutput);
        $this->assertSame('claude-sonnet-4-6', $result->model);
        $this->assertSame('msg_1', $result->rawResponse['id']);
        $this->assertGreaterThan(0, $result->latencyMs);
        $this->assertEqualsWithDelta(0.033, $result->estimatedCost, 0.0000001);

        $this->assertCount(2, $result->outputFiles);
        $this->assertSame('index.html', $result->outputFiles[0]->filename);
        $this->assertSame('text/html', $result->outputFiles[0]->mimeType);
        $this->assertSame('<!DOCTYPE html><p>Hi</p>', $result->outputFiles[0]->contents);
        $this->assertSame('output.svg', $result->outputFiles[1]->filename);
        $this->assertSame('image/svg+xml', $result->outputFiles[1]->mimeType);
        $this->assertSame('<svg><circle/></svg>', $result->outputFiles[1]->contents);
    }

    #[Test]
    public function it_treats_a_bare_html_document_and_bare_svg_as_files(): void
    {
        $this->fakeResponse('<!DOCTYPE html><html><body><svg width="1"></svg></body></html>');

        $result = (new AnthropicDriver)->execute($this->adapter(), $this->createPromptVersion());

        $this->assertSame(['index.html', 'output.svg'], array_map(fn ($f) => $f->filename, $result->outputFiles));
        $this->assertSame('<svg width="1"></svg>', $result->outputFiles[1]->contents);
    }

    #[Test]
    public function it_returns_no_files_for_plain_text_and_zero_cost_for_unknown_models(): void
    {
        $this->fakeResponse('Just words');

        $result = (new AnthropicDriver)->execute(
            $this->adapter(['config' => ['model' => 'unknown-model']]),
            $this->createPromptVersion(),
        );

        $this->assertSame([], $result->outputFiles);
        $this->assertSame(0.0, $result->estimatedCost);
    }

    #[Test]
    public function it_uses_the_configured_http_timeout(): void
    {
        config(['refinery.anthropic.timeout' => 321]);
        $timeouts = [];
        Http::fake(function ($request, $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'] ?? null;

            return Http::response(['content' => [['type' => 'text', 'text' => 'x']], 'usage' => []]);
        });

        (new AnthropicDriver)->execute($this->adapter(), $this->createPromptVersion());

        $this->assertSame([321], $timeouts);
    }

    #[Test]
    public function it_prices_the_seeded_adapter_models(): void
    {
        $this->seed(\Database\Seeders\AdapterSeeder::class);
        $this->fakeResponse('x');

        foreach (Adapter::query()->where('provider', 'Anthropic')->get() as $adapter) {
            $result = (new AnthropicDriver)->execute($adapter, $this->createPromptVersion());

            $this->assertGreaterThan(0, $result->estimatedCost, $adapter->slug);
        }
    }

    #[Test]
    public function it_fails_without_an_api_key_and_makes_no_request(): void
    {
        config(['services.anthropic.key' => null]);
        Http::fake();

        $result = (new AnthropicDriver)->execute($this->adapter(), $this->createPromptVersion());

        $this->assertSame(TestRunStatus::Failed, $result->status);
        $this->assertSame('ANTHROPIC_API_KEY is not configured.', $result->errorMessage);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_fails_with_the_api_error_message(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'type' => 'error',
            'error' => ['type' => 'invalid_request_error', 'message' => 'max_tokens too large'],
        ], 400)]);

        $result = (new AnthropicDriver)->execute($this->adapter(), $this->createPromptVersion());

        $this->assertSame(TestRunStatus::Failed, $result->status);
        $this->assertSame('max_tokens too large', $result->errorMessage);
    }

    #[Test]
    public function it_requires_a_model_in_the_config(): void
    {
        $driver = new AnthropicDriver;

        $this->assertTrue($driver->validateConfig($this->adapter()));
        $this->assertFalse($driver->validateConfig($this->adapter(['config' => ['max_tokens' => 10]])));
    }
}
