<?php

namespace Tests\Feature\Filament\Resources\Prompts\RelationManagers;

use App\Filament\Resources\Prompts\Pages\EditPrompt;
use App\Filament\Resources\Prompts\RelationManagers\VersionsRelationManager;
use App\Models\Prompt;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(VersionsRelationManager::class)]
class VersionsRelationManagerTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    #[Test]
    public function it_creates_a_branch_from_a_version(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $version = $this->createPromptVersion();

        Livewire::test(VersionsRelationManager::class, [
            'ownerRecord' => Prompt::findOrFail($version->prompt_id),
            'pageClass' => EditPrompt::class,
        ])
            ->callAction(TestAction::make('branch_from_here')->table($version), [
                'branch_name' => 'concise-tone',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified("Branch 'concise-tone' created");

        $this->assertDatabaseHas('prompt_branches', [
            'prompt_id' => $version->prompt_id,
            'name' => 'concise-tone',
            'base_version_id' => $version->id,
            'created_by' => $user->id,
        ]);
    }
}
