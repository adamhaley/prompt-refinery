<?php

namespace Tests\Feature\Services;

use App\Enums\PromptKind;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\Models\Prompt;
use App\Models\PromptReferenceImage;
use App\Models\PromptVersion;
use App\Models\User;
use App\Services\StyleSpecInjector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(StyleSpecInjector::class)]
class StyleSpecInjectorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function createVersion(array $arguments = []): PromptVersion
    {
        config(['queue.default' => 'sync']);
        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(...array_merge([
            'name' => 'Prompt '.Str::random(6),
            'slug' => 'prompt-'.Str::lower(Str::random(8)),
            'summary' => null,
            'categories' => ['image'],
            'createdBy' => User::factory()->create()->id,
        ], $arguments))->persist());

        return Prompt::findOrFail($id)->currentVersion;
    }

    #[Test]
    public function it_returns_the_system_prompt_unchanged_without_a_style_spec(): void
    {
        $version = $this->createVersion(['systemPrompt' => 'Be brief.']);

        $injector = new StyleSpecInjector;

        $this->assertSame('Be brief.', $injector->systemPromptFor($version));
        $this->assertCount(0, $injector->referenceImagesFor($version));
    }

    #[Test]
    public function it_appends_the_style_spec_block(): void
    {
        $spec = $this->createVersion([
            'name' => 'Brand Look',
            'kind' => PromptKind::StyleSpec->value,
            'systemPrompt' => 'Use warm tones.',
            'userPromptTemplate' => 'Soft light.',
            'developerPrompt' => null,
        ]);
        PromptReferenceImage::factory()->create([
            'prompt_version_id' => $spec->id,
            'filename' => 'palette.png',
            'caption' => 'Palette',
        ]);
        PromptReferenceImage::factory()->create([
            'prompt_version_id' => $spec->id,
            'filename' => 'plain.png',
            'position' => 1,
        ]);

        $version = $this->createVersion([
            'systemPrompt' => 'Be brief.',
            'styleSpecVersionId' => $spec->id,
        ]);

        $injector = new StyleSpecInjector;

        $this->assertSame(
            "Be brief.\n\nStyle spec: Brand Look (main v1)\nUse warm tones.\nSoft light.\nReference image: palette.png - Palette\nReference image: plain.png",
            $injector->systemPromptFor($version),
        );
        $this->assertSame(['palette.png', 'plain.png'], $injector->referenceImagesFor($version)->pluck('filename')->all());
    }
}
