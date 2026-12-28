<?php

namespace Tests\Feature\Models;

use App\Enums\BackgroundRule;
use App\Enums\PrimitiveStatus;
use App\Models\Adapter;
use App\Models\Artifact;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\PromptVersion;
use App\Models\TestRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(Primitive::class)]
#[CoversClass(PrimitiveType::class)]
class PrimitiveTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_resolves_every_relation(): void
    {
        $primitive = Primitive::factory()->create()->fresh();

        $this->assertInstanceOf(PrimitiveType::class, $primitive->primitiveType);
        $this->assertInstanceOf(Artifact::class, $primitive->sourceArtifact);
        $this->assertInstanceOf(Artifact::class, $primitive->artifact);
        $this->assertNotSame($primitive->sourceArtifact->id, $primitive->artifact->id);
        $this->assertInstanceOf(TestRun::class, $primitive->testRun);
        $this->assertInstanceOf(PromptVersion::class, $primitive->promptVersion);
        $this->assertInstanceOf(Adapter::class, $primitive->adapter);
        $this->assertInstanceOf(User::class, $primitive->promoter);
        $this->assertTrue($primitive->primitiveType->primitives->contains($primitive));
    }

    #[Test]
    public function it_casts_attributes(): void
    {
        $primitive = Primitive::factory()->create(['tags' => ['icon']])->fresh();

        $this->assertSame(['icon'], $primitive->tags);
        $this->assertSame(PrimitiveStatus::Active, $primitive->status);
        $this->assertSame(BackgroundRule::Transparent, $primitive->primitiveType->background_rule);
        $this->assertSame(['image/svg+xml'], $primitive->primitiveType->allowed_mime_types);
        $this->assertSame(1, $primitive->primitiveType->layer);
    }

    #[Test]
    public function the_active_scope_excludes_retired_primitives(): void
    {
        $active = Primitive::factory()->create();
        $retired = Primitive::factory()->retired()->create();

        $ids = Primitive::query()->active()->pluck('id');

        $this->assertTrue($ids->contains($active->id));
        $this->assertFalse($ids->contains($retired->id));
        $this->assertNotNull($retired->fresh()->retired_at);
    }
}
