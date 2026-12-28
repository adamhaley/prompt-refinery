<?php

namespace Tests\Feature\Actions;

use App\Actions\ReviewArtifactAction;
use App\Enums\ArtifactReviewStatus;
use App\Models\Artifact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(ReviewArtifactAction::class)]
class ReviewArtifactActionTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    private function createArtifact(?string $state = null): Artifact
    {
        $factory = $state === null ? Artifact::factory() : Artifact::factory()->{$state}();

        return $factory->create(['test_run_id' => $this->createTestRun()->id])->fresh();
    }

    #[Test]
    public function a_new_artifact_defaults_to_pending(): void
    {
        $artifact = $this->createArtifact();

        $this->assertSame(ArtifactReviewStatus::Pending, $artifact->review_status);
        $this->assertNull($artifact->reviewed_by);
        $this->assertNull($artifact->reviewed_at);
    }

    #[Test]
    public function it_records_the_reviewer_and_time_when_approving(): void
    {
        $this->freezeSecond();
        $reviewer = User::factory()->create();

        $artifact = app(ReviewArtifactAction::class)($this->createArtifact(), ArtifactReviewStatus::Approved, $reviewer);

        $this->assertSame(ArtifactReviewStatus::Approved, $artifact->review_status);
        $this->assertTrue($artifact->reviewer->is($reviewer));
        $this->assertTrue($artifact->reviewed_at->equalTo(now()));
    }

    #[Test]
    public function it_records_the_reviewer_and_time_when_rejecting(): void
    {
        $this->freezeSecond();
        $reviewer = User::factory()->create();

        $artifact = app(ReviewArtifactAction::class)($this->createArtifact(), ArtifactReviewStatus::Rejected, $reviewer);

        $this->assertSame(ArtifactReviewStatus::Rejected, $artifact->review_status);
        $this->assertSame($reviewer->id, $artifact->reviewed_by);
        $this->assertTrue($artifact->reviewed_at->equalTo(now()));
    }

    #[Test]
    public function resetting_to_pending_clears_the_reviewer_and_time(): void
    {
        $artifact = $this->createArtifact('approved');
        $this->assertNotNull($artifact->reviewed_by);

        $artifact = app(ReviewArtifactAction::class)($artifact, ArtifactReviewStatus::Pending, User::factory()->create());

        $this->assertSame(ArtifactReviewStatus::Pending, $artifact->review_status);
        $this->assertNull($artifact->reviewed_by);
        $this->assertNull($artifact->reviewed_at);
    }
}
