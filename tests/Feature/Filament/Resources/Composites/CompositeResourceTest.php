<?php

namespace Tests\Feature\Filament\Resources\Composites;

use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use App\Filament\Resources\Composites\CompositeResource;
use App\Filament\Resources\Composites\Pages\ListComposites;
use App\Filament\Resources\Composites\Pages\ViewComposite;
use App\Models\Artifact;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CompositeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    private function renderedComposite(array $attributes = []): Composite
    {
        $composite = Composite::factory()->create($attributes);
        $composite->update([
            'render_artifact_id' => Artifact::factory()->create([
                'test_run_id' => $composite->test_run_id,
                'filename' => 'render.png',
                'mime_type' => 'image/png',
            ])->id,
        ]);

        return $composite->fresh();
    }

    public function test_lists_composites(): void
    {
        $composite = $this->renderedComposite();
        $failed = Composite::factory()->failed()->create();

        Livewire::test(ListComposites::class)
            ->assertCanSeeTableRecords([$composite, $failed])
            ->assertTableColumnExists('render')
            ->assertSee('Rendered')
            ->assertSee('Failed');
    }

    public function test_view_shows_render_bindings_and_values(): void
    {
        $primitive = Primitive::factory()->create(['name' => 'Bound icon']);
        $parent = Composite::factory()->create();
        $composite = $this->renderedComposite([
            'bindings' => ['icon' => $primitive->id],
            'values' => ['headline' => 'Hello'],
            'width' => 800,
            'height' => 400,
            'parent_composite_id' => $parent->id,
        ]);

        Livewire::test(ViewComposite::class, ['record' => $composite->getKey()])
            ->assertSee(route('artifacts.show', $composite->renderArtifact))
            ->assertSee(route('artifacts.download', $composite->layoutArtifact))
            ->assertSee('icon')
            ->assertSee('Bound icon')
            ->assertSee('headline: Hello')
            ->assertSee('800 × 400')
            ->assertSee('#'.$parent->id);
    }

    public function test_view_shows_error_message_for_failed_composite(): void
    {
        $composite = Composite::factory()->failed('Renderer exploded.')->create();

        Livewire::test(ViewComposite::class, ['record' => $composite->getKey()])
            ->assertSee('Renderer exploded.');
    }

    public function test_rerender_action_creates_child_composite_and_redirects(): void
    {
        Storage::fake('artifacts');
        $renderer = new class implements RendererInterface
        {
            public function render(string $html, int $width, int $height): RenderResult
            {
                return RenderResult::success('png-bytes');
            }
        };
        $this->app->instance(RendererInterface::class, $renderer);

        $type = PrimitiveType::factory()->create(['slug' => 'ui-icon']);
        $old = Primitive::factory()->create(['primitive_type_id' => $type->id]);
        $new = Primitive::factory()->create(['primitive_type_id' => $type->id]);
        $composite = $this->renderedComposite(['bindings' => ['icon' => $old->id]]);
        $composite->layoutPromptVersion->update(['user_prompt_template' => 'Title {{headline}} {{icon:ui-icon}}']);
        Storage::disk('artifacts')->put($composite->layoutArtifact->path, '<main>{{icon}} {{headline}}</main>');
        $new->artifact->update(['mime_type' => 'image/svg+xml']);
        Storage::disk('artifacts')->put($new->artifact->path, '<svg/>');

        $page = Livewire::test(ViewComposite::class, ['record' => $composite->getKey()])
            ->assertActionExists('rerender')
            ->callAction('rerender', ['bindings' => ['icon' => $new->id], 'values' => ['headline' => 'Yo']]);

        $child = Composite::query()->where('parent_composite_id', $composite->id)->firstOrFail();
        $page->assertHasNoActionErrors()->assertRedirect(CompositeResource::getUrl('view', ['record' => $child]));
        $this->assertSame(['icon' => $new->id], $child->bindings);
    }

    public function test_promote_action_creates_primitive_and_redirects(): void
    {
        Storage::fake('artifacts');
        config(['filesystems.artifacts_disk' => 'artifacts']);
        $type = PrimitiveType::factory()->create([
            'layer' => 2,
            'allowed_mime_types' => ['image/png'],
            'aspect_ratio' => null,
            'min_width' => null,
            'max_width' => null,
            'min_height' => null,
            'max_height' => null,
            'background_rule' => \App\Enums\BackgroundRule::Any,
            'post_processing_steps' => [],
        ]);
        $composite = $this->renderedComposite();
        $composite->renderArtifact->update(['path' => 'renders/r.png']);
        Storage::disk('artifacts')->put('renders/r.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        $page = Livewire::test(ViewComposite::class, ['record' => $composite->getKey()])
            ->assertActionExists('promote')
            ->callAction('promote', ['primitive_type_id' => $type->id, 'name' => 'Card', 'tags' => ['a']]);

        $primitive = Primitive::query()->where('composite_id', $composite->id)->firstOrFail();
        $page->assertHasNoActionErrors()
            ->assertRedirect(\App\Filament\Resources\Primitives\PrimitiveResource::getUrl('view', ['record' => $primitive]));
    }
}
