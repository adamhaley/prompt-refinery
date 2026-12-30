<?php

namespace Tests\Feature\Seeders;

use App\Contracts\RendererInterface;
use App\Contracts\RenderResult;
use App\Models\Adapter;
use App\Models\Composite;
use App\Models\Prompt;
use App\Models\User;
use Database\Seeders\AdapterSeeder;
use Database\Seeders\PrimitiveSeeder;
use Database\Seeders\PromptSeeder;
use Database\Seeders\StyleSpecSeeder;
use Database\Seeders\TestRunSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(StyleSpecSeeder::class)]
class StyleSpecSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedAll(): void
    {
        Storage::fake('artifacts');
        $this->app->instance(RendererInterface::class, new class implements RendererInterface
        {
            public function render(string $html, int $width, int $height): RenderResult
            {
                return new RenderResult(true, 'png-bytes');
            }
        });

        User::factory()->create(['email' => 'test@example.com']);
        $this->seed([AdapterSeeder::class, PromptSeeder::class, TestRunSeeder::class, PrimitiveSeeder::class]);
        $this->seed(StyleSpecSeeder::class);
    }

    #[Test]
    public function it_creates_the_prompts_with_their_kinds(): void
    {
        $this->seedAll();

        $this->assertSame('style_spec', Prompt::where('slug', 'refinery-house-style')->firstOrFail()->kind->value);
        $this->assertSame('generation', Prompt::where('slug', 'svg-icon-generator')->firstOrFail()->kind->value);
        $this->assertNotNull(Prompt::where('slug', 'og-card-layout')->first());
        $this->assertSame('mock-coder-1', Adapter::where('slug', 'mock-layout-coder')->firstOrFail()->config['model']);
    }

    #[Test]
    public function it_links_the_generation_prompt_to_the_style_spec(): void
    {
        $this->seedAll();

        $spec = Prompt::where('slug', 'refinery-house-style')->firstOrFail();

        foreach (['svg-icon-generator', 'og-card-layout'] as $slug) {
            $this->assertSame(
                $spec->current_version_id,
                Prompt::where('slug', $slug)->firstOrFail()->currentVersion->style_spec_version_id,
            );
        }
    }

    #[Test]
    public function it_stores_the_reference_image(): void
    {
        $this->seedAll();

        Storage::disk('artifacts')->assertExists('reference-images/refinery-house-style.svg');
        $image = Prompt::where('slug', 'refinery-house-style')->firstOrFail()->currentVersion->referenceImages->first();
        $this->assertSame('reference-images/refinery-house-style.svg', $image->path);
    }

    #[Test]
    public function it_creates_a_composite(): void
    {
        $this->seedAll();

        $this->assertSame(1, Composite::count());
    }

    #[Test]
    public function it_creates_no_duplicates_when_run_twice(): void
    {
        $this->seedAll();
        $this->seed(StyleSpecSeeder::class);

        foreach (['refinery-house-style', 'svg-icon-generator', 'og-card-layout'] as $slug) {
            $this->assertSame(1, Prompt::where('slug', $slug)->count());
        }
        $this->assertSame(1, Adapter::where('slug', 'mock-layout-coder')->count());
        $this->assertSame(1, Composite::count());
    }
}
