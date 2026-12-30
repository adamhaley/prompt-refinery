<?php

namespace Tests\Feature\Filament\Resources\Primitives;

use App\Enums\PrimitiveStatus;
use App\Enums\PromptKind;
use App\Filament\Resources\Primitives\Pages\ListPrimitives;
use App\Filament\Resources\Primitives\PrimitiveResource;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class PrimitiveResourceTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_lists_active_and_hides_retired_by_default(): void
    {
        $active = Primitive::factory()->create();
        $retired = Primitive::factory()->retired()->create();

        Livewire::test(ListPrimitives::class)
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$retired])
            ->filterTable('status', PrimitiveStatus::Retired->value)
            ->assertCanSeeTableRecords([$retired])
            ->assertCanNotSeeTableRecords([$active]);
    }

    public function test_filters_by_type_layer_and_tag(): void
    {
        $typeA = PrimitiveType::factory()->create(['layer' => 1]);
        $typeB = PrimitiveType::factory()->create(['layer' => 2]);
        $a = Primitive::factory()->create(['primitive_type_id' => $typeA->id, 'tags' => ['red']]);
        $b = Primitive::factory()->create(['primitive_type_id' => $typeB->id, 'tags' => ['blue']]);

        Livewire::test(ListPrimitives::class)
            ->filterTable('primitive_type_id', $typeA->id)
            ->assertCanSeeTableRecords([$a])
            ->assertCanNotSeeTableRecords([$b]);

        Livewire::test(ListPrimitives::class)
            ->filterTable('layer', 2)
            ->assertCanSeeTableRecords([$b])
            ->assertCanNotSeeTableRecords([$a]);

        Livewire::test(ListPrimitives::class)
            ->filterTable('tag', ['tag' => 'red'])
            ->assertCanSeeTableRecords([$a])
            ->assertCanNotSeeTableRecords([$b]);
    }

    public function test_filters_by_style_spec_prompt(): void
    {
        $specA = $this->createPromptVersion();
        $specB = $this->createPromptVersion();
        $specA->prompt->update(['kind' => PromptKind::StyleSpec]);
        $specB->prompt->update(['kind' => PromptKind::StyleSpec]);
        $a = Primitive::factory()->create(['style_spec_version_id' => $specA->id]);
        $b = Primitive::factory()->create(['style_spec_version_id' => $specB->id]);
        $none = Primitive::factory()->create();

        Livewire::test(ListPrimitives::class)
            ->assertTableFilterExists('style_spec')
            ->filterTable('style_spec', $specA->prompt_id)
            ->assertCanSeeTableRecords([$a])
            ->assertCanNotSeeTableRecords([$b, $none]);
    }

    public function test_style_spec_filter_lists_only_style_spec_prompts(): void
    {
        $spec = $this->createPromptVersion();
        $spec->prompt->update(['kind' => PromptKind::StyleSpec, 'name' => 'Only Spec']);
        $generation = $this->createPromptVersion();
        $generation->prompt->update(['name' => 'Plain Generation']);

        $options = Livewire::test(ListPrimitives::class)->instance()->getTable()->getFilter('style_spec')->getOptions();

        $this->assertSame(['Only Spec'], array_values($options));
    }

    public function test_retire_action_retires_without_deleting(): void
    {
        $primitive = Primitive::factory()->create();

        Livewire::test(ListPrimitives::class)
            ->callAction(TestAction::make('retire')->table($primitive))
            ->assertHasNoErrors();

        $primitive->refresh();
        $this->assertSame(PrimitiveStatus::Retired, $primitive->status);
        $this->assertNotNull($primitive->retired_at);
    }

    public function test_retire_action_is_hidden_for_retired_primitives(): void
    {
        $retired = Primitive::factory()->retired()->create();

        Livewire::test(ListPrimitives::class)
            ->filterTable('status', PrimitiveStatus::Retired->value)
            ->assertActionHidden(TestAction::make('retire')->table($retired));
    }

    public function test_table_rows_link_to_view_page(): void
    {
        $primitive = Primitive::factory()->create();

        $this->assertSame(
            PrimitiveResource::getUrl('view', ['record' => $primitive]),
            PrimitiveResource::getUrl('view', ['record' => $primitive->getRouteKey()]),
        );

        Livewire::test(ListPrimitives::class)
            ->assertTableActionExists('retire')
            ->assertSeeHtml(PrimitiveResource::getUrl('view', ['record' => $primitive]));
    }
}
