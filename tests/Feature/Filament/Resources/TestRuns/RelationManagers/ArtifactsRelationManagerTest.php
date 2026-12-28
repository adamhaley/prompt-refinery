<?php

namespace Tests\Feature\Filament\Resources\TestRuns\RelationManagers;

use App\Actions\StoreArtifactAction;
use App\Enums\ArtifactReviewStatus;
use App\Filament\Resources\TestRuns\Pages\ViewTestRun;
use App\Filament\Resources\TestRuns\RelationManagers\ArtifactsRelationManager;
use App\Models\Artifact;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\TestRun;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(ArtifactsRelationManager::class)]
class ArtifactsRelationManagerTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><circle cx="32" cy="32" r="20"/></svg>';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        config(['filesystems.artifacts_disk' => 'artifacts']);

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function storeArtifact(string $name = 'star-icon.svg', string $contents = self::SVG): Artifact
    {
        return app(StoreArtifactAction::class)($this->createTestRun(), $name, 'image/svg+xml', $contents);
    }

    private function relationManager(Artifact $artifact): Testable
    {
        return Livewire::test(ArtifactsRelationManager::class, [
            'ownerRecord' => TestRun::findOrFail($artifact->test_run_id),
            'pageClass' => ViewTestRun::class,
        ]);
    }

    #[Test]
    public function it_shows_the_relation_manager_on_the_view_page(): void
    {
        $artifact = $this->storeArtifact();

        Livewire::test(ViewTestRun::class, ['record' => $artifact->test_run_id])
            ->assertOk()
            ->assertSeeLivewire(ArtifactsRelationManager::class);

        $this->relationManager($artifact)
            ->assertOk()
            ->assertSee('Artifacts for review')
            ->assertCanSeeTableRecords([$artifact])
            ->assertSee('star-icon.svg')
            ->assertSee('Pending');
    }

    #[Test]
    public function it_hides_the_relation_manager_for_runs_without_artifacts(): void
    {
        $testRun = $this->createTestRun();

        Livewire::test(ViewTestRun::class, ['record' => $testRun->getRouteKey()])
            ->assertOk()
            ->assertDontSeeLivewire(ArtifactsRelationManager::class);
    }

    #[Test]
    public function it_approves_an_artifact_as_the_current_user(): void
    {
        $artifact = $this->storeArtifact();

        $this->relationManager($artifact)
            ->callAction(TestAction::make('approve')->table($artifact))
            ->assertHasNoErrors();

        $artifact->refresh();
        $this->assertSame(ArtifactReviewStatus::Approved, $artifact->review_status);
        $this->assertSame($this->user->id, $artifact->reviewed_by);
    }

    #[Test]
    public function it_hides_approve_for_approved_artifacts(): void
    {
        $artifact = $this->storeArtifact();
        $artifact->update(['review_status' => ArtifactReviewStatus::Approved]);

        $this->relationManager($artifact)
            ->assertActionHidden(TestAction::make('approve')->table($artifact))
            ->assertActionVisible(TestAction::make('reject')->table($artifact));
    }

    #[Test]
    public function it_rejects_an_artifact_as_the_current_user(): void
    {
        $artifact = $this->storeArtifact();

        $this->relationManager($artifact)
            ->callAction(TestAction::make('reject')->table($artifact))
            ->assertHasNoErrors();

        $artifact->refresh();
        $this->assertSame(ArtifactReviewStatus::Rejected, $artifact->review_status);
        $this->assertSame($this->user->id, $artifact->reviewed_by);
    }

    #[Test]
    public function it_hides_reject_and_promote_for_rejected_artifacts(): void
    {
        $artifact = $this->storeArtifact();
        $artifact->update(['review_status' => ArtifactReviewStatus::Rejected]);

        $this->relationManager($artifact)
            ->assertActionHidden(TestAction::make('reject')->table($artifact))
            ->assertActionHidden(TestAction::make('promote')->table($artifact))
            ->assertActionVisible(TestAction::make('approve')->table($artifact));
    }

    #[Test]
    public function it_defaults_the_promote_name_to_the_filename_without_extension(): void
    {
        $artifact = $this->storeArtifact();

        $this->relationManager($artifact)
            ->mountAction(TestAction::make('promote')->table($artifact))
            ->assertSchemaStateSet(['name' => 'star-icon']);
    }

    #[Test]
    public function it_creates_a_primitive_when_promotion_passes(): void
    {
        $artifact = $this->storeArtifact();
        $type = PrimitiveType::factory()->create(['post_processing_steps' => ['optimize_svg']]);

        $this->relationManager($artifact)
            ->callAction(TestAction::make('promote')->table($artifact), [
                'primitive_type_id' => $type->id,
                'name' => 'Star',
                'tags' => ['icon', 'star'],
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Artifact promoted to primitive');

        $primitive = Primitive::query()->sole();
        $this->assertSame('Star', $primitive->name);
        $this->assertSame($type->id, $primitive->primitive_type_id);
        $this->assertSame($artifact->id, $primitive->source_artifact_id);
        $this->assertSame(['icon', 'star'], $primitive->tags);
        $this->assertSame($this->user->id, $primitive->promoted_by);
        $this->assertSame(ArtifactReviewStatus::Approved, $artifact->fresh()->review_status);
    }

    #[Test]
    public function it_creates_nothing_and_notifies_when_promotion_fails(): void
    {
        $artifact = $this->storeArtifact('wide.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="64" viewBox="0 0 128 64"><circle cx="32" cy="32" r="20"/></svg>');
        $type = PrimitiveType::factory()->create(['post_processing_steps' => ['optimize_svg']]);

        $this->relationManager($artifact)
            ->callAction(TestAction::make('promote')->table($artifact), [
                'primitive_type_id' => $type->id,
                'name' => 'Wide',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Artifact could not be promoted');

        $this->assertSame(0, Primitive::query()->count());
        $this->assertSame(ArtifactReviewStatus::Pending, $artifact->fresh()->review_status);
    }

    #[Test]
    public function it_requires_a_type_and_name_to_promote(): void
    {
        $artifact = $this->storeArtifact();

        $this->relationManager($artifact)
            ->callAction(TestAction::make('promote')->table($artifact), [
                'primitive_type_id' => null,
                'name' => '',
            ])
            ->assertHasFormErrors(['primitive_type_id' => 'required', 'name' => 'required']);

        $this->assertSame(0, Primitive::query()->count());
    }
}
