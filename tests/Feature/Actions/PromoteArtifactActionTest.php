<?php

namespace Tests\Feature\Actions;

use App\Actions\PromoteArtifactAction;
use App\Actions\ReviewArtifactAction;
use App\Actions\StoreArtifactAction;
use App\Enums\ArtifactReviewStatus;
use App\Enums\PrimitiveStatus;
use App\Models\Artifact;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class PromoteArtifactActionTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><circle cx="32" cy="32" r="20"/></svg>';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        config(['filesystems.artifacts_disk' => 'artifacts']);
    }

    private function svgType(): PrimitiveType
    {
        return PrimitiveType::factory()->create(['post_processing_steps' => ['optimize_svg']]);
    }

    private function storeArtifact(string $mime = 'image/svg+xml', string $name = 'icon.svg', string $contents = self::SVG): Artifact
    {
        return app(StoreArtifactAction::class)($this->createTestRun(), $name, $mime, $contents);
    }

    public function test_passing_svg_is_promoted_with_full_provenance(): void
    {
        $promoter = User::factory()->create();
        $artifact = $this->storeArtifact();
        $type = $this->svgType();

        $primitive = app(PromoteArtifactAction::class)($artifact, $type, 'Star', ['a', 'b'], $promoter);

        $this->assertSame($type->id, $primitive->primitive_type_id);
        $this->assertSame('Star', $primitive->name);
        $this->assertSame($artifact->id, $primitive->source_artifact_id);
        $this->assertNotNull($primitive->artifact_id);
        $this->assertNotSame($artifact->id, $primitive->artifact_id);
        $this->assertSame($artifact->test_run_id, $primitive->artifact->test_run_id);
        $this->assertSame($artifact->test_run_id, $primitive->test_run_id);
        $this->assertSame($artifact->testRun->prompt_version_id, $primitive->prompt_version_id);
        $this->assertSame($artifact->testRun->adapter_id, $primitive->adapter_id);
        $this->assertSame(['a', 'b'], $primitive->tags);
        $this->assertContains('optimize_svg', $primitive->post_processing_applied);
        $this->assertSame(PrimitiveStatus::Active, $primitive->status);
        $this->assertSame($promoter->id, $primitive->promoted_by);
    }

    public function test_copies_style_spec_version_id_from_test_run(): void
    {
        $spec = $this->createPromptVersion();
        $testRun = $this->createTestRun(['style_spec_version_id' => $spec->id]);
        $artifact = app(StoreArtifactAction::class)($testRun, 'icon.svg', 'image/svg+xml', self::SVG);

        $primitive = app(PromoteArtifactAction::class)($artifact, $this->svgType(), 'Star', [], User::factory()->create());

        $this->assertSame($spec->id, $primitive->style_spec_version_id);
    }

    public function test_style_spec_version_id_is_null_without_one_on_test_run(): void
    {
        $primitive = app(PromoteArtifactAction::class)($this->storeArtifact(), $this->svgType(), 'Star', [], User::factory()->create());

        $this->assertNull($primitive->style_spec_version_id);
    }

    public function test_source_artifact_is_approved(): void
    {
        $promoter = User::factory()->create();
        $artifact = $this->storeArtifact();

        app(PromoteArtifactAction::class)($artifact, $this->svgType(), 'Star', [], $promoter);

        $artifact->refresh();
        $this->assertSame(ArtifactReviewStatus::Approved, $artifact->review_status);
        $this->assertSame($promoter->id, $artifact->reviewed_by);
    }

    public function test_contract_failure_throws_and_creates_nothing(): void
    {
        $artifact = $this->storeArtifact('text/plain', 'note.txt', 'hello');
        $artifactCount = Artifact::count();

        try {
            app(PromoteArtifactAction::class)($artifact, $this->svgType(), 'Nope', [], User::factory()->create());
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('artifact', $e->errors());
        }

        $this->assertSame(0, Primitive::count());
        $this->assertSame($artifactCount, Artifact::count());
    }

    public function test_rejected_artifact_cannot_be_promoted(): void
    {
        $user = User::factory()->create();
        $artifact = app(ReviewArtifactAction::class)($this->storeArtifact(), ArtifactReviewStatus::Rejected, $user);

        try {
            app(PromoteArtifactAction::class)($artifact, $this->svgType(), 'Nope', [], $user);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(['Rejected artifacts cannot be promoted.'], $e->errors()['artifact']);
        }

        $this->assertSame(0, Primitive::count());
    }
}
