<?php

namespace Tests\Feature\EventSourcing;

use App\Enums\PromptKind;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\EventSourcing\Events\PromptCreated;
use App\EventSourcing\Events\PromptVersionCreated;
use App\EventSourcing\Projectors\PromptProjector;
use App\Models\Prompt;
use App\Models\PromptReferenceImage;
use App\Models\PromptVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(PromptAggregate::class)]
#[CoversClass(PromptProjector::class)]
#[CoversClass(PromptCreated::class)]
#[CoversClass(PromptVersionCreated::class)]
class PromptAggregateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
        $this->user = User::factory()->create();
    }

    /**
     * @return array{disk: string, path: string, filename: string, mime_type: string, size_bytes: int, caption: ?string}
     */
    private function referenceImage(string $filename, ?string $caption = null): array
    {
        return [
            'disk' => 'artifacts',
            'path' => 'reference-images/'.Str::uuid().'-'.$filename,
            'filename' => $filename,
            'mime_type' => 'image/png',
            'size_bytes' => 1234,
            'caption' => $caption,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function createPrompt(array $arguments = []): Prompt
    {
        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(...array_merge([
            'name' => 'Style Prompt',
            'slug' => 'style-prompt-'.Str::lower(Str::random(8)),
            'summary' => null,
            'categories' => ['image'],
            'createdBy' => $this->user->id,
            'systemPrompt' => 'Describe the style.',
        ], $arguments))->persist());

        return Prompt::findOrFail($id);
    }

    #[Test]
    public function it_creates_a_branch(): void
    {
        $prompt = $this->createPrompt();

        PromptAggregate::retrieve($prompt->id)
            ->createBranch(
                branchName: 'experiment',
                baseVersionId: $prompt->current_version_id,
                createdBy: $this->user->id,
            )
            ->persist();

        $this->assertDatabaseHas('prompt_branches', [
            'prompt_id' => $prompt->id,
            'name' => 'experiment',
            'base_version_id' => $prompt->current_version_id,
            'created_by' => $this->user->id,
        ]);
    }

    #[Test]
    public function it_defaults_the_kind_to_generation_without_reference_images(): void
    {
        $prompt = $this->createPrompt();

        $this->assertSame(PromptKind::Generation, $prompt->kind);
        $this->assertCount(0, $prompt->currentVersion->referenceImages);
    }

    #[Test]
    public function it_projects_kind_and_reference_images_on_create(): void
    {
        $prompt = $this->createPrompt([
            'kind' => PromptKind::StyleSpec->value,
            'referenceImages' => [
                $this->referenceImage('first.png', 'Palette'),
                $this->referenceImage('second.png'),
            ],
        ]);

        $this->assertSame(PromptKind::StyleSpec, $prompt->kind);

        $images = $prompt->currentVersion->referenceImages;
        $this->assertSame(['first.png', 'second.png'], $images->pluck('filename')->all());
        $this->assertSame([0, 1], $images->pluck('position')->all());
        $this->assertSame('Palette', $images->first()->caption);
        $this->assertNull($images->last()->caption);
        $this->assertSame('artifacts', $images->first()->disk);
        $this->assertSame(1234, $images->first()->size_bytes);
    }

    #[Test]
    public function it_projects_reference_images_on_add_version(): void
    {
        $prompt = $this->createPrompt(['kind' => PromptKind::StyleSpec->value]);

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->addVersion(
                branchName: 'main',
                parentVersionId: $prompt->current_version_id,
                createdBy: $this->user->id,
                title: 'v2',
                referenceImages: [
                    $this->referenceImage('b.png'),
                    $this->referenceImage('a.png', 'Lighting'),
                ],
            )
            ->persist());

        $newVersion = $prompt->fresh()->currentVersion;

        $this->assertSame(2, $newVersion->version_number);
        $this->assertSame(['b.png', 'a.png'], $newVersion->referenceImages->pluck('filename')->all());
        $this->assertSame([0, 1], $newVersion->referenceImages->pluck('position')->all());
        $this->assertSame(0, PromptReferenceImage::query()->where('prompt_version_id', $prompt->current_version_id)->count());
    }

    #[Test]
    public function it_copies_reference_images_on_restore(): void
    {
        $prompt = $this->createPrompt([
            'kind' => PromptKind::StyleSpec->value,
            'referenceImages' => [
                $this->referenceImage('one.png', 'First'),
                $this->referenceImage('two.png', 'Second'),
            ],
        ]);
        $originalVersionId = $prompt->current_version_id;

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->addVersion(
                branchName: 'main',
                parentVersionId: $originalVersionId,
                createdBy: $this->user->id,
                title: 'v2',
            )
            ->persist());

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->restoreVersion(
                fromVersionId: $originalVersionId,
                branchName: 'main',
                parentVersionId: $prompt->fresh()->current_version_id,
                restoredBy: $this->user->id,
                title: 'Restored',
            )
            ->persist());

        $restored = $prompt->fresh()->currentVersion;
        $original = PromptVersion::findOrFail($originalVersionId);

        $this->assertTrue($restored->is_restored);
        $this->assertNotSame($originalVersionId, $restored->id);
        $this->assertSame(
            $original->referenceImages->map->only(['disk', 'path', 'filename', 'mime_type', 'size_bytes', 'position', 'caption'])->all(),
            $restored->referenceImages->map->only(['disk', 'path', 'filename', 'mime_type', 'size_bytes', 'position', 'caption'])->all(),
        );
        $this->assertCount(2, $restored->referenceImages);
        $this->assertCount(2, $original->referenceImages);
    }

    #[Test]
    public function it_constructs_old_style_prompt_created_events(): void
    {
        $event = new PromptCreated(
            name: 'Old',
            slug: 'old',
            summary: null,
            categories: ['chat'],
            createdBy: 1,
            initialVersionId: (string) Str::uuid(),
            initialTitle: 'Old',
            systemPrompt: null,
            userPromptTemplate: null,
            developerPrompt: null,
            notes: null,
        );

        $this->assertSame('generation', $event->kind);
        $this->assertSame([], $event->referenceImages);
    }

    #[Test]
    public function it_constructs_old_style_prompt_version_created_events(): void
    {
        $event = new PromptVersionCreated(
            versionId: (string) Str::uuid(),
            versionNumber: 2,
            branchName: 'main',
            parentVersionId: null,
            title: 'Old',
            systemPrompt: null,
            userPromptTemplate: null,
            developerPrompt: null,
            notes: null,
            createdBy: 1,
        );

        $this->assertSame([], $event->referenceImages);
    }

    #[Test]
    public function it_stores_the_style_spec_version_id_on_create_and_add_version(): void
    {
        $spec = $this->createPrompt(['kind' => PromptKind::StyleSpec->value])->currentVersion;
        $prompt = $this->createPrompt(['styleSpecVersionId' => $spec->id]);

        $this->assertSame($spec->id, $prompt->currentVersion->style_spec_version_id);
        $this->assertTrue($prompt->currentVersion->styleSpecVersion->is($spec));

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->addVersion(
                branchName: 'main',
                parentVersionId: $prompt->current_version_id,
                createdBy: $this->user->id,
                styleSpecVersionId: $spec->id,
            )
            ->persist());

        $this->assertSame($spec->id, $prompt->fresh()->currentVersion->style_spec_version_id);
    }

    #[Test]
    public function it_copies_the_style_spec_version_id_when_restoring(): void
    {
        $spec = $this->createPrompt(['kind' => PromptKind::StyleSpec->value])->currentVersion;
        $prompt = $this->createPrompt(['styleSpecVersionId' => $spec->id]);
        $originalVersionId = $prompt->current_version_id;

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->addVersion(branchName: 'main', parentVersionId: $originalVersionId, createdBy: $this->user->id)
            ->persist());

        $this->assertNull($prompt->fresh()->currentVersion->style_spec_version_id);

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->restoreVersion(
                fromVersionId: $originalVersionId,
                branchName: 'main',
                parentVersionId: $prompt->fresh()->current_version_id,
                restoredBy: $this->user->id,
            )
            ->persist());

        $this->assertSame($spec->id, $prompt->fresh()->currentVersion->style_spec_version_id);
    }
}
