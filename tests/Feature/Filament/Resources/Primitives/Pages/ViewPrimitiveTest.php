<?php

namespace Tests\Feature\Filament\Resources\Primitives\Pages;

use App\Enums\PrimitiveStatus;
use App\Enums\PromptKind;
use App\Filament\Resources\Primitives\Pages\ViewPrimitive;
use App\Filament\Resources\TestRuns\TestRunResource;
use App\Models\Primitive;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class ViewPrimitiveTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_shows_provenance_and_preview_urls(): void
    {
        $primitive = Primitive::factory()->create([
            'tags' => ['hero'],
            'post_processing_applied' => ['upscale'],
        ]);
        $primitive->artifact->update(['mime_type' => 'image/png', 'filename' => 'final.png']);
        $primitive->load(['promptVersion.prompt', 'testRun', 'sourceArtifact', 'adapter', 'promoter']);

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->assertOk()
            ->assertSee($primitive->name)
            ->assertSee($primitive->promoter->name)
            ->assertSee($primitive->promptVersion->prompt->name)
            ->assertSee($primitive->promptVersion->branch_name)
            ->assertSee('v'.$primitive->promptVersion->version_number)
            ->assertSee($primitive->adapter->name)
            ->assertSee($primitive->sourceArtifact->filename)
            ->assertSee('hero')
            ->assertSee('upscale')
            ->assertSee('final.png')
            ->assertSee('image/png')
            ->assertSeeHtml('src="'.e(route('artifacts.show', $primitive->artifact)).'"')
            ->assertSeeHtml('href="'.e(route('artifacts.download', $primitive->artifact)).'"')
            ->assertSeeHtml('href="'.e(TestRunResource::getUrl('view', ['record' => $primitive->testRun])).'"');
    }

    public function test_shows_style_spec_in_provenance(): void
    {
        $spec = $this->createPromptVersion();
        $spec->prompt->update(['name' => 'Brand Look', 'kind' => PromptKind::StyleSpec]);
        $primitive = Primitive::factory()->create(['style_spec_version_id' => $spec->id]);

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->assertSee('Style spec')
            ->assertSee(sprintf('Brand Look (%s v%s)', $spec->branch_name, $spec->version_number));
    }

    public function test_style_spec_shows_placeholder_when_missing(): void
    {
        $primitive = Primitive::factory()->create();

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->assertSee('Style spec')
            ->assertSeeHtml('—');
    }

    public function test_non_image_shows_download_without_img(): void
    {
        $primitive = Primitive::factory()->create();
        $primitive->artifact->update(['mime_type' => 'application/pdf']);

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->assertSeeHtml('href="'.e(route('artifacts.download', $primitive->artifact)).'"')
            ->assertDontSeeHtml('src="'.e(route('artifacts.show', $primitive->artifact)).'"');
    }

    public function test_retire_header_action_retires_primitive(): void
    {
        $primitive = Primitive::factory()->create();

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->callAction(TestAction::make('retire'))
            ->assertHasNoErrors();

        $primitive->refresh();
        $this->assertSame(PrimitiveStatus::Retired, $primitive->status);
        $this->assertNotNull($primitive->retired_at);
    }

    public function test_retire_header_action_hidden_when_retired(): void
    {
        $primitive = Primitive::factory()->retired()->create();

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->assertActionHidden('retire');
    }

    public function test_shows_composite_link_when_promoted_from_composite(): void
    {
        $composite = \App\Models\Composite::factory()->create();
        $primitive = Primitive::factory()->create(['composite_id' => $composite->id]);

        Livewire::test(ViewPrimitive::class, ['record' => $primitive->getRouteKey()])
            ->assertSee('Composite')
            ->assertSee(\App\Filament\Resources\Composites\CompositeResource::getUrl('view', ['record' => $composite]));
    }
}
