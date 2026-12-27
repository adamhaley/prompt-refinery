<?php

namespace Tests\Feature\Filament\Resources\Prompts\RelationManagers;

use App\Filament\Resources\Prompts\Pages\EditPrompt;
use App\Filament\Resources\Prompts\RelationManagers\TestRunsRelationManager;
use App\Models\Prompt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(TestRunsRelationManager::class)]
class TestRunsRelationManagerTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    #[Test]
    public function it_shows_model_and_cost_in_the_table(): void
    {
        $run = $this->createTestRun(['model' => 'table-model-x', 'estimated_cost' => 0.012345]);

        Livewire::test(TestRunsRelationManager::class, [
            'ownerRecord' => Prompt::findOrFail($run->prompt_id),
            'pageClass' => EditPrompt::class,
        ])
            ->assertSee('table-model-x')
            ->assertSee('0.012345');
    }

    #[Test]
    public function it_compares_two_runs_side_by_side(): void
    {
        $runA = $this->createTestRun(['model' => 'model-alpha', 'estimated_cost' => 0.111111]);
        $runB = $runA->replicate()->fill(['model' => 'model-beta', 'estimated_cost' => 0.222222]);
        $runB->save();

        Livewire::test(TestRunsRelationManager::class, [
            'ownerRecord' => Prompt::findOrFail($runA->prompt_id),
            'pageClass' => EditPrompt::class,
        ])
            ->mountAction(\Filament\Actions\Testing\TestAction::make('compare_runs')->table())
            ->fillForm(['run_a_id' => $runA->id, 'run_b_id' => $runB->id])
            ->assertSee('model-alpha')
            ->assertSee('model-beta')
            ->assertSee('$0.111111')
            ->assertSee('$0.222222');
    }
}
