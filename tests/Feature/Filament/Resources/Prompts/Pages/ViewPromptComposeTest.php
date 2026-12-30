<?php

namespace Tests\Feature\Filament\Resources\Prompts\Pages;

use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use App\Enums\AdapterCategory;
use App\Filament\Resources\Prompts\Pages\ViewPrompt;
use App\Models\Adapter;
use App\Models\Artifact;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\Prompt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class ViewPromptComposeTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        $this->actingAs(User::factory()->create());

        $this->app->instance(RendererInterface::class, new class implements RendererInterface
        {
            public function render(string $html, int $width, int $height): RenderResult
            {
                return RenderResult::success(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
            }
        });
    }

    private function promptWithTemplate(string $template): Prompt
    {
        $version = $this->createPromptVersion();
        $version->update(['user_prompt_template' => $template]);

        return $version->prompt;
    }

    private function iconPrimitive(PrimitiveType $type): Primitive
    {
        $artifact = Artifact::factory()->create([
            'test_run_id' => $this->createTestRun()->id,
            'path' => 'test/'.uniqid().'.svg',
            'mime_type' => 'image/svg+xml',
        ]);
        Storage::disk('artifacts')->put($artifact->path, '<svg/>');

        return Primitive::factory()->create(['primitive_type_id' => $type->id, 'artifact_id' => $artifact->id]);
    }

    public function test_compose_is_hidden_without_slots(): void
    {
        $prompt = $this->promptWithTemplate('Plain {{message}}');

        Livewire::test(ViewPrompt::class, ['record' => $prompt->getKey()])
            ->assertActionHidden('compose');
    }

    public function test_compose_creates_a_composite_and_redirects(): void
    {
        $type = PrimitiveType::factory()->create(['slug' => 'icon', 'name' => 'Icon']);
        $primitive = $this->iconPrimitive($type);
        $adapter = Adapter::factory()->create(['category' => AdapterCategory::Coding]);
        $prompt = $this->promptWithTemplate('Card {{headline}} with {{logo:icon}}');

        Livewire::test(ViewPrompt::class, ['record' => $prompt->getKey()])
            ->assertActionVisible('compose')
            ->callAction('compose', [
                'adapter_id' => $adapter->id,
                'bindings' => ['logo' => $primitive->id],
                'values' => ['headline' => 'Hi'],
                'width' => 800,
                'height' => 400,
            ])
            ->assertHasNoActionErrors()
            ->assertRedirect();

        $composite = Composite::query()->firstOrFail();
        $this->assertSame(['logo' => $primitive->id], $composite->bindings);
        $this->assertSame(['headline' => 'Hi'], $composite->values);
        $this->assertSame([800, 400], [$composite->width, $composite->height]);
    }

    public function test_compose_shows_errors_for_a_missing_binding(): void
    {
        $type = PrimitiveType::factory()->create(['slug' => 'icon']);
        $adapter = Adapter::factory()->create(['category' => AdapterCategory::Coding]);
        $prompt = $this->promptWithTemplate('Card {{headline}} with {{logo:icon}}');

        Livewire::test(ViewPrompt::class, ['record' => $prompt->getKey()])
            ->callAction('compose', [
                'adapter_id' => $adapter->id,
                'bindings' => [],
                'values' => ['headline' => 'Hi'],
                'width' => 800,
                'height' => 400,
            ])
            ->assertHasActionErrors(['bindings.logo']);

        $this->assertSame(0, Composite::query()->count());
    }
}
