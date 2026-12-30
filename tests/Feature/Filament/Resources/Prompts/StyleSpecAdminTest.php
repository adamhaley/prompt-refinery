<?php

namespace Tests\Feature\Filament\Resources\Prompts;

use App\Enums\PromptKind;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\Filament\Resources\Prompts\Pages\CreatePrompt;
use App\Filament\Resources\Prompts\Pages\EditPrompt;
use App\Filament\Resources\Prompts\Pages\ListPrompts;
use App\Filament\Resources\Prompts\Pages\ViewPrompt;
use App\Models\Prompt;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StyleSpecAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
        Storage::fake('artifacts');
        $this->actingAs(User::factory()->create());
    }

    private function makePrompt(string $name, PromptKind $kind, ?string $styleSpecVersionId = null): Prompt
    {
        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(
            name: $name,
            slug: Str::slug($name).'-'.Str::lower(Str::random(6)),
            summary: null,
            categories: [],
            createdBy: auth()->id(),
            title: $name,
            systemPrompt: 'System',
            kind: $kind->value,
            styleSpecVersionId: $styleSpecVersionId,
        )->persist());

        return Prompt::findOrFail($id);
    }

    #[Test]
    public function it_creates_a_style_spec_with_an_uploaded_image(): void
    {
        Livewire::test(CreatePrompt::class)
            ->fillForm([
                'kind' => 'style_spec',
                'name' => 'Brand look',
                'slug' => 'brand-look',
                'reference_images' => [UploadedFile::fake()->image('ref.png')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $prompt = Prompt::where('slug', 'brand-look')->firstOrFail();
        $this->assertSame(PromptKind::StyleSpec, $prompt->kind);

        $image = $prompt->currentVersion->referenceImages()->firstOrFail();
        $this->assertSame('artifacts', $image->disk);
        $this->assertStringStartsWith('reference-images/', $image->path);
        $this->assertSame('image/png', $image->mime_type);
        Storage::disk('artifacts')->assertExists($image->path);
    }

    #[Test]
    public function it_creates_a_generation_prompt_linked_to_a_style_spec_version(): void
    {
        $styleSpec = $this->makePrompt('Brand look', PromptKind::StyleSpec);
        $versionId = $styleSpec->current_version_id;

        Livewire::test(CreatePrompt::class)
            ->assertFormFieldVisible('style_spec_version_id')
            ->assertFormFieldHidden('reference_images')
            ->assertFormFieldExists('style_spec_version_id', fn ($field) => $field->getOptions() === [$versionId => 'Brand look — main v1'])
            ->fillForm([
                'name' => 'Hero',
                'slug' => 'hero',
                'style_spec_version_id' => $versionId,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $prompt = Prompt::where('slug', 'hero')->firstOrFail();
        $this->assertSame(PromptKind::Generation, $prompt->kind);
        $this->assertSame($versionId, $prompt->currentVersion->style_spec_version_id);
    }

    #[Test]
    public function editing_keeps_the_style_spec_link(): void
    {
        $styleSpec = $this->makePrompt('Brand look', PromptKind::StyleSpec);
        $versionId = $styleSpec->current_version_id;
        $prompt = $this->makePrompt('Hero', PromptKind::Generation, $versionId);

        Livewire::test(EditPrompt::class, ['record' => $prompt->getKey()])
            ->assertFormSet(['style_spec_version_id' => $versionId])
            ->assertFormFieldHidden('kind')
            ->fillForm(['notes' => 'tweak'])
            ->call('save')
            ->assertHasNoFormErrors();

        $current = $prompt->fresh()->currentVersion;
        $this->assertSame(2, $current->version_number);
        $this->assertSame($versionId, $current->style_spec_version_id);
    }

    #[Test]
    public function editing_a_style_spec_keeps_its_reference_images_without_a_new_upload(): void
    {
        Livewire::test(CreatePrompt::class)
            ->fillForm([
                'kind' => 'style_spec',
                'name' => 'Brand look',
                'slug' => 'brand-look',
                'reference_images' => [UploadedFile::fake()->image('ref.png')],
            ])
            ->call('create');

        $prompt = Prompt::where('slug', 'brand-look')->firstOrFail();
        $originalPath = $prompt->currentVersion->referenceImages()->firstOrFail()->path;

        Livewire::test(EditPrompt::class, ['record' => $prompt->getKey()])
            ->assertFormFieldVisible('reference_images')
            ->fillForm(['notes' => 'again'])
            ->call('save')
            ->assertHasNoFormErrors();

        $current = $prompt->fresh()->currentVersion;
        $this->assertSame(2, $current->version_number);
        $this->assertSame([$originalPath], $current->referenceImages->pluck('path')->all());

        Livewire::test(ViewPrompt::class, ['record' => $prompt->getKey()])
            ->assertSuccessful();
    }

    #[Test]
    public function the_table_can_be_filtered_by_kind(): void
    {
        $styleSpec = $this->makePrompt('Brand look', PromptKind::StyleSpec);
        $generation = $this->makePrompt('Hero', PromptKind::Generation);

        Livewire::test(ListPrompts::class)
            ->assertCanSeeTableRecords([$styleSpec, $generation])
            ->filterTable('kind', 'style_spec')
            ->assertCanSeeTableRecords([$styleSpec])
            ->assertCanNotSeeTableRecords([$generation]);
    }
}
