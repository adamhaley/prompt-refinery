<?php

namespace Tests\Feature\Filament\Resources\Composites;

use App\Filament\Resources\Composites\Pages\ListComposites;
use App\Filament\Resources\Composites\Pages\ViewComposite;
use App\Models\Artifact;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
