<?php

namespace Tests\Feature\Filament\Resources\Primitives\Pages;

use App\Enums\PrimitiveStatus;
use App\Filament\Resources\Primitives\Pages\ViewPrimitive;
use App\Filament\Resources\TestRuns\TestRunResource;
use App\Models\Primitive;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ViewPrimitiveTest extends TestCase
{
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
}
