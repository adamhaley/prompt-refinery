<?php

namespace Tests\Feature\Filament\Resources\PrimitiveTypes;

use App\Enums\BackgroundRule;
use App\Filament\Resources\PrimitiveTypes\Pages\CreatePrimitiveType;
use App\Filament\Resources\PrimitiveTypes\Pages\EditPrimitiveType;
use App\Filament\Resources\PrimitiveTypes\Pages\ListPrimitiveTypes;
use App\Models\PrimitiveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrimitiveTypeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_lists_primitive_types(): void
    {
        $types = PrimitiveType::factory()->count(2)->sequence(['name' => 'Alpha icon'], ['name' => 'Beta photo'])->create();

        Livewire::test(ListPrimitiveTypes::class)
            ->assertOk()
            ->assertCanSeeTableRecords($types)
            ->assertSee('Transparent');
    }

    public function test_creates_a_primitive_type(): void
    {
        Livewire::test(CreatePrimitiveType::class)
            ->fillForm([
                'name' => 'Hero Image',
                'slug' => 'hero-image',
                'layer' => 2,
                'allowed_mime_types' => ['image/png'],
                'aspect_ratio' => '16:9',
                'background_rule' => BackgroundRule::Opaque->value,
                'post_processing_steps' => ['optimize_svg'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $type = PrimitiveType::query()->where('slug', 'hero-image')->firstOrFail();
        $this->assertSame(2, $type->layer);
        $this->assertSame(['image/png'], $type->allowed_mime_types);
        $this->assertSame(BackgroundRule::Opaque, $type->background_rule);
        $this->assertSame(['optimize_svg'], $type->post_processing_steps);
    }

    public function test_rejects_invalid_aspect_ratio(): void
    {
        Livewire::test(CreatePrimitiveType::class)
            ->fillForm([
                'name' => 'Bad',
                'slug' => 'bad',
                'layer' => 1,
                'allowed_mime_types' => ['image/png'],
                'aspect_ratio' => 'wide',
                'background_rule' => BackgroundRule::Any->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['aspect_ratio']);

        $this->assertDatabaseMissing('primitive_types', ['slug' => 'bad']);
    }

    public function test_requires_name_and_mime_types(): void
    {
        Livewire::test(CreatePrimitiveType::class)
            ->fillForm(['name' => null, 'allowed_mime_types' => []])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'allowed_mime_types' => 'required']);
    }

    public function test_edits_a_primitive_type(): void
    {
        $type = PrimitiveType::factory()->create(['post_processing_steps' => ['optimize_svg']]);

        Livewire::test(EditPrimitiveType::class, ['record' => $type->getRouteKey()])
            ->assertFormSet(['name' => 'SVG icon'])
            ->fillForm(['name' => 'Renamed', 'layer' => 3])
            ->call('save')
            ->assertHasNoFormErrors();

        $type->refresh();
        $this->assertSame('Renamed', $type->name);
        $this->assertSame(3, $type->layer);
    }
}
