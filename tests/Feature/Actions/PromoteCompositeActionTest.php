<?php

namespace Tests\Feature\Actions;

use App\Actions\PromoteCompositeAction;
use App\Actions\StoreArtifactAction;
use App\Enums\BackgroundRule;
use App\Enums\PrimitiveStatus;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PromoteCompositeActionTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        config(['filesystems.artifacts_disk' => 'artifacts']);
    }

    private function compositeType(int $layer): PrimitiveType
    {
        return PrimitiveType::factory()->create([
            'layer' => $layer,
            'allowed_mime_types' => ['image/png'],
            'aspect_ratio' => null,
            'min_width' => null,
            'max_width' => null,
            'min_height' => null,
            'max_height' => null,
            'background_rule' => BackgroundRule::Any,
            'post_processing_steps' => [],
        ]);
    }

    private function renderedComposite(array $attributes = []): Composite
    {
        $composite = Composite::factory()->create($attributes);
        $render = app(StoreArtifactAction::class)($composite->testRun, 'render.png', 'image/png', base64_decode(self::PNG));
        $composite->update(['render_artifact_id' => $render->id]);

        return $composite->fresh();
    }

    public function test_promotes_rendered_composite_with_provenance(): void
    {
        $bound = Primitive::factory()->create();
        $composite = $this->renderedComposite(['bindings' => ['icon' => $bound->id]]);
        $promoter = User::factory()->create();

        $primitive = app(PromoteCompositeAction::class)($composite, $this->compositeType(2), 'Card', ['x'], $promoter);

        $this->assertSame($composite->render_artifact_id, $primitive->source_artifact_id);
        $this->assertSame($composite->id, $primitive->composite_id);
        $this->assertSame($composite->test_run_id, $primitive->test_run_id);
        $this->assertSame($composite->testRun->prompt_version_id, $primitive->prompt_version_id);
        $this->assertSame($composite->testRun->adapter_id, $primitive->adapter_id);
        $this->assertSame($composite->testRun->style_spec_version_id, $primitive->style_spec_version_id);
        $this->assertNotSame($composite->render_artifact_id, $primitive->artifact_id);
        $this->assertSame(PrimitiveStatus::Active, $primitive->status);
        $this->assertSame(['x'], $primitive->tags);
        $this->assertTrue($composite->primitives->contains($primitive));
        $this->assertTrue($primitive->composite->is($composite));
    }

    public function test_rejects_layer_not_higher_than_bound_primitives(): void
    {
        $bound = Primitive::factory()->create(['primitive_type_id' => $this->compositeType(2)->id]);
        $composite = $this->renderedComposite(['bindings' => ['icon' => $bound->id]]);

        try {
            app(PromoteCompositeAction::class)($composite, $this->compositeType(2), 'Card', [], User::factory()->create());
            $this->fail('Expected ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertContains('A composite must be promoted to a higher layer than its primitives.', $exception->errors()['composite']);
        }

        $this->assertSame(1, Primitive::query()->count());
    }

    public function test_rejects_failed_composite(): void
    {
        $composite = Composite::factory()->failed()->create();

        $this->expectException(ValidationException::class);

        app(PromoteCompositeAction::class)($composite, $this->compositeType(2), 'Card', [], User::factory()->create());
    }
}
