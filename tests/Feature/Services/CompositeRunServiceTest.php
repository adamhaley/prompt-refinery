<?php

namespace Tests\Feature\Services;

use App\Adapters\MockAdapterDriver;
use App\Contracts\AdapterDriverInterface;
use App\Contracts\AdapterExecutionResult;
use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use App\Enums\AdapterCategory;
use App\Enums\CompositeStatus;
use App\Models\Adapter;
use App\Models\Artifact;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\PromptVersion;
use App\Models\TestRun;
use App\Models\User;
use App\Services\CompositeRunService;
use Database\Factories\AdapterFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class FakeRenderer implements RendererInterface
{
    /** @var list<array{html: string, width: int, height: int}> */
    public array $calls = [];

    public function __construct(private RenderResult $result) {}

    public function render(string $html, int $width, int $height): RenderResult
    {
        $this->calls[] = ['html' => $html, 'width' => $width, 'height' => $height];

        return $this->result;
    }
}

class ProseOnlyCodingDriver implements AdapterDriverInterface
{
    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        return AdapterExecutionResult::success('Sorry, I can only describe the layout.', [], [], 5);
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

class MarkdownHtmlAdapterDriver extends ProseOnlyCodingDriver
{
    public function execute(Adapter $adapter, PromptVersion $version): AdapterExecutionResult
    {
        return AdapterExecutionResult::success("Here you go:\n```html\n<main>{{icon}} {{headline}}</main>\n```", [], [], 5);
    }
}

#[CoversClass(CompositeRunService::class)]
#[CoversClass(Composite::class)]
class CompositeRunServiceTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private FakeRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        $this->app->bind(MockAdapterDriver::class, fn () => new MockAdapterDriver(false));
        $this->fakeRenderer(RenderResult::success(base64_decode(self::PNG)));
    }

    private function fakeRenderer(RenderResult $result): void
    {
        $this->renderer = new FakeRenderer($result);
        $this->app->instance(RendererInterface::class, $this->renderer);
    }

    private function layoutVersion(): PromptVersion
    {
        $version = $this->createPromptVersion();
        $version->update(['user_prompt_template' => 'Make a card titled {{headline}} with {{icon:'.$this->iconType()->slug.'}}.']);

        return $version->fresh();
    }

    private function iconType(): PrimitiveType
    {
        return PrimitiveType::query()->where('slug', 'test-icon')->first()
            ?? PrimitiveType::factory()->create(['slug' => 'test-icon', 'name' => 'Test icon']);
    }

    private function iconPrimitive(): Primitive
    {
        $artifact = Artifact::factory()->create([
            'test_run_id' => $this->createTestRun()->id,
            'path' => 'test/'.uniqid().'.svg',
            'mime_type' => 'image/svg+xml',
        ]);
        Storage::disk('artifacts')->put($artifact->path, '<svg id="bound-icon"/>');

        return Primitive::factory()->create(['primitive_type_id' => $this->iconType()->id, 'artifact_id' => $artifact->id]);
    }

    private function codingAdapter(array $attributes = []): Adapter
    {
        return AdapterFactory::new()->create(['category' => AdapterCategory::Coding, ...$attributes]);
    }

    #[Test]
    public function it_renders_a_composite_from_the_adapter_layout(): void
    {
        $version = $this->layoutVersion();
        $primitive = $this->iconPrimitive();
        $userId = User::factory()->create()->id;

        $composite = app(CompositeRunService::class)->run($this->codingAdapter(), $version, ['icon' => $primitive->id], ['headline' => 'Hello & welcome'], $userId, 800, 400);

        $this->assertSame(CompositeStatus::Rendered, $composite->status);
        $this->assertNull($composite->error_message);
        $this->assertSame(['icon' => $primitive->id], $composite->bindings);
        $this->assertSame(['headline' => 'Hello & welcome'], $composite->values);
        $this->assertSame($userId, $composite->created_by);
        $this->assertSame($version->id, $composite->layout_prompt_version_id);
        $this->assertSame($version->id, $composite->testRun->prompt_version_id);
        $this->assertSame([800, 400], [$composite->width, $composite->height]);

        $this->assertSame('layout.html', $composite->layoutArtifact->filename);
        $this->assertStringContainsString('{{icon}}', $composite->layoutArtifact->contents());
        $this->assertSame('render.png', $composite->renderArtifact->filename);
        $this->assertSame('image/png', $composite->renderArtifact->mime_type);
        $this->assertSame(base64_decode(self::PNG), $composite->renderArtifact->contents());

        $this->assertCount(1, $this->renderer->calls);
        $this->assertSame(800, $this->renderer->calls[0]['width']);
        $this->assertSame(400, $this->renderer->calls[0]['height']);
        $this->assertStringContainsString('<svg id="bound-icon"/>', $this->renderer->calls[0]['html']);
        $this->assertTrue($composite->boundPrimitives()['icon']->is($primitive));
    }

    #[Test]
    public function it_sends_the_rendered_prompt_without_changing_the_version(): void
    {
        $version = $this->layoutVersion();
        $template = $version->user_prompt_template;

        $composite = app(CompositeRunService::class)->run($this->codingAdapter(), $version, ['icon' => $this->iconPrimitive()->id], ['headline' => 'Hi'], User::factory()->create()->id);

        $messages = collect($composite->testRun->rendered_request['messages']);
        $userMessage = $messages->firstWhere('role', 'user')['content'];
        $this->assertStringStartsWith('Make a card titled Hi with {{icon}}.', $userMessage);
        $this->assertStringContainsString('Primitive slots:', $userMessage);
        $this->assertSame($template, $version->fresh()->user_prompt_template);
    }

    #[Test]
    public function it_takes_the_layout_from_an_html_block_in_the_output(): void
    {
        $composite = app(CompositeRunService::class)->run(
            $this->codingAdapter(['driver_class' => MarkdownHtmlAdapterDriver::class]),
            $this->layoutVersion(),
            ['icon' => $this->iconPrimitive()->id],
            ['headline' => 'Hi'],
            User::factory()->create()->id,
        );

        $this->assertSame(CompositeStatus::Rendered, $composite->status);
        $this->assertSame("<main>{{icon}} {{headline}}</main>\n", $composite->layoutArtifact->contents());
        $this->assertSame("<main><svg id=\"bound-icon\"/> Hi</main>\n", $this->renderer->calls[0]['html']);
    }

    #[Test]
    public function it_rejects_unbound_or_mistyped_slots(): void
    {
        $wrongType = Primitive::factory()->create();

        try {
            app(CompositeRunService::class)->run($this->codingAdapter(), $this->layoutVersion(), ['icon' => $wrongType->id], [], User::factory()->create()->id);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $e) {
            $this->assertSame(['Slot icon needs a test-icon primitive.'], $e->errors()['bindings']);
        }

        $this->assertSame(0, Composite::query()->count());
        $this->assertSame([], $this->renderer->calls);
    }

    #[Test]
    public function it_rejects_a_missing_binding(): void
    {
        $this->expectException(ValidationException::class);

        app(CompositeRunService::class)->run($this->codingAdapter(), $this->layoutVersion(), [], [], User::factory()->create()->id);
    }

    #[Test]
    public function it_fails_the_composite_when_rendering_fails(): void
    {
        $this->fakeRenderer(RenderResult::failure('Chromium crashed'));

        $composite = app(CompositeRunService::class)->run($this->codingAdapter(), $this->layoutVersion(), ['icon' => $this->iconPrimitive()->id], ['headline' => 'Hi'], User::factory()->create()->id);

        $this->assertSame(CompositeStatus::Failed, $composite->status);
        $this->assertSame('Chromium crashed', $composite->error_message);
        $this->assertNull($composite->render_artifact_id);
        $this->assertSame('layout.html', $composite->layoutArtifact->filename);
        $this->assertTrue($composite->exists);
    }

    #[Test]
    public function it_fails_the_composite_when_the_adapter_returns_no_html(): void
    {
        $composite = app(CompositeRunService::class)->run(
            $this->codingAdapter(['driver_class' => ProseOnlyCodingDriver::class]),
            $this->layoutVersion(),
            ['icon' => $this->iconPrimitive()->id],
            [],
            User::factory()->create()->id,
        );

        $this->assertSame(CompositeStatus::Failed, $composite->status);
        $this->assertSame('Adapter returned no HTML layout.', $composite->error_message);
        $this->assertNull($composite->layout_artifact_id);
        $this->assertNull($composite->render_artifact_id);
        $this->assertSame([], $this->renderer->calls);
    }

    private function originalComposite(): Composite
    {
        $version = $this->layoutVersion();
        $composite = app(CompositeRunService::class)->run($this->codingAdapter(), $version, ['icon' => $this->iconPrimitive()->id], ['headline' => 'Hi'], User::factory()->create()->id);
        $this->renderer->calls = [];

        return $composite;
    }

    #[Test]
    public function it_rerenders_with_swapped_primitives_without_calling_an_adapter(): void
    {
        $original = $this->originalComposite();
        $swapped = $this->iconPrimitive();
        $testRunCount = TestRun::query()->count();
        $this->app->bind(MockAdapterDriver::class, fn () => $this->fail('Driver must not be resolved.'));
        $userId = User::factory()->create()->id;

        $composite = app(CompositeRunService::class)->rerender($original, ['icon' => $swapped->id], ['headline' => 'Bye'], $userId);

        $this->assertNotSame($original->id, $composite->id);
        $this->assertSame($original->id, $composite->parent_composite_id);
        $this->assertSame(CompositeStatus::Rendered, $composite->status);
        $this->assertSame($original->test_run_id, $composite->test_run_id);
        $this->assertSame($original->layout_prompt_version_id, $composite->layout_prompt_version_id);
        $this->assertSame($original->layout_artifact_id, $composite->layout_artifact_id);
        $this->assertSame(['icon' => $swapped->id], $composite->bindings);
        $this->assertSame(['headline' => 'Bye'], $composite->values);
        $this->assertSame($userId, $composite->created_by);
        $this->assertNotSame($original->render_artifact_id, $composite->render_artifact_id);
        $this->assertSame('render.png', $composite->renderArtifact->filename);
        $this->assertSame($original->test_run_id, $composite->renderArtifact->test_run_id);
        $this->assertSame($testRunCount, TestRun::query()->count());
        $this->assertCount(1, $this->renderer->calls);
        $this->assertStringContainsString('<svg id="bound-icon"/>', $this->renderer->calls[0]['html']);
    }

    #[Test]
    public function it_rejects_invalid_bindings_when_rerendering(): void
    {
        $original = $this->originalComposite();
        $count = Composite::query()->count();

        try {
            app(CompositeRunService::class)->rerender($original, ['icon' => Primitive::factory()->create()->id], [], User::factory()->create()->id);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $e) {
            $this->assertSame(['Slot icon needs a test-icon primitive.'], $e->errors()['bindings']);
        }

        $this->assertSame($count, Composite::query()->count());
        $this->assertSame([], $this->renderer->calls);
    }

    #[Test]
    public function it_rejects_missing_bindings_when_rerendering(): void
    {
        $original = $this->originalComposite();

        $this->expectException(ValidationException::class);

        app(CompositeRunService::class)->rerender($original, [], [], User::factory()->create()->id);
    }

    #[Test]
    public function it_records_a_failed_composite_when_the_rerender_fails(): void
    {
        $original = $this->originalComposite();
        $this->fakeRenderer(RenderResult::failure('Chromium crashed'));

        $composite = app(CompositeRunService::class)->rerender($original, $original->bindings, [], User::factory()->create()->id);

        $this->assertSame(CompositeStatus::Failed, $composite->status);
        $this->assertSame('Chromium crashed', $composite->error_message);
        $this->assertSame($original->id, $composite->parent_composite_id);
    }

    #[Test]
    public function the_factory_builds_a_composite_with_a_parent(): void
    {
        $parent = Composite::factory()->create();
        $child = Composite::factory()->failed()->create(['parent_composite_id' => $parent->id]);

        $this->assertTrue($child->parent->is($parent));
        $this->assertSame(CompositeStatus::Failed, $child->status);
        $this->assertSame('Failed', $child->status->label());
        $this->assertNotNull($child->creator);
        $this->assertNotNull($child->layoutPromptVersion);
    }
}
