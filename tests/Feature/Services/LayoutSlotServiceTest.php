<?php

namespace Tests\Feature\Services;

use App\Models\Artifact;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Services\LayoutSlotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(LayoutSlotService::class)]
class LayoutSlotServiceTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    private LayoutSlotService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        $this->service = new LayoutSlotService;
    }

    private function makePrimitive(string $slug, string $mime, string $contents, bool $retired = false): Primitive
    {
        $type = PrimitiveType::query()->where('slug', $slug)->first()
            ?? PrimitiveType::factory()->create(['slug' => $slug, 'name' => ucfirst($slug).' Type']);
        $artifact = Artifact::factory()->create([
            'test_run_id' => $this->createTestRun()->id,
            'disk' => 'artifacts',
            'path' => 'test/'.uniqid().'.bin',
            'mime_type' => $mime,
        ]);
        Storage::disk('artifacts')->put($artifact->path, $contents);

        $factory = Primitive::factory();

        if ($retired) {
            $factory = $factory->retired();
        }

        return $factory->create(['primitive_type_id' => $type->id, 'artifact_id' => $artifact->id]);
    }

    #[Test]
    public function slots_are_extracted_and_deduplicated(): void
    {
        $slots = $this->service->slots('{{icon:svg-icon}} {{headline}} {{icon:svg-icon}} {{logo:svg-icon}}');

        $this->assertSame([
            ['name' => 'icon', 'primitive_type_slug' => 'svg-icon'],
            ['name' => 'logo', 'primitive_type_slug' => 'svg-icon'],
        ], $slots);
    }

    #[Test]
    public function slots_is_empty_without_slots(): void
    {
        $this->assertSame([], $this->service->slots('Hello {{headline}}'));
        $this->assertSame([], $this->service->slots('Plain text'));
    }

    #[Test]
    public function value_names_are_unique_and_exclude_primitive_slots(): void
    {
        $this->assertSame(['headline', 'body_1'], $this->service->valueNames('{{headline}} {{icon:svg-icon}} {{body_1}} {{headline}} {{Bad}}'));
        $this->assertSame([], $this->service->valueNames('none'));
    }

    #[Test]
    public function render_prompt_replaces_values_and_lists_slots(): void
    {
        $name = PrimitiveType::query()->where('slug', 'svg-icon')->value('name')
            ?? PrimitiveType::factory()->create(['slug' => 'svg-icon', 'name' => 'SVG Icon'])->name;

        $result = $this->service->renderPrompt('Title {{headline}} with {{icon:svg-icon}} and {{icon:svg-icon}} {{missing}}', ['headline' => 'Hi']);

        $this->assertStringStartsWith('Title Hi with {{icon}} and {{icon}} {{missing}}', $result);
        $this->assertStringContainsString("\n\nPrimitive slots: write each literal token below exactly where that primitive goes; it is replaced with the primitive at render time.\n- {{icon}} ({$name})", $result);
        $this->assertSame(1, substr_count($result, '- {{icon}}'));
    }

    #[Test]
    public function render_prompt_without_slots_has_no_slot_paragraph(): void
    {
        $this->assertSame('Hello World', $this->service->renderPrompt('Hello {{name}}', ['name' => 'World']));
    }

    #[Test]
    public function binding_failures_reports_missing_wrong_type_and_inactive(): void
    {
        $good = $this->makePrimitive('svg-icon', 'image/svg+xml', '<svg/>');
        $wrong = $this->makePrimitive('photo', 'image/png', 'x');
        $retired = $this->makePrimitive('badge', 'image/svg+xml', '<svg/>', true);

        $slots = [
            ['name' => 'a', 'primitive_type_slug' => 'svg-icon'],
            ['name' => 'b', 'primitive_type_slug' => 'svg-icon'],
            ['name' => 'c', 'primitive_type_slug' => 'svg-icon'],
            ['name' => 'd', 'primitive_type_slug' => 'badge'],
        ];

        $failures = $this->service->bindingFailures($slots, ['a' => $good, 'b' => $wrong, 'd' => $retired]);

        $this->assertCount(3, $failures);
        $this->assertStringContainsString('b', $failures[0]);
        $this->assertStringContainsString('c', $failures[1]);
        $this->assertStringContainsString('not active', $failures[2]);
        $this->assertSame([], $this->service->bindingFailures([$slots[0]], ['a' => $good]));
        $this->assertSame([], $this->service->bindingFailures([], []));
    }

    #[Test]
    public function fill_layout_inlines_svg_without_xml_declaration(): void
    {
        $icon = $this->makePrimitive('svg-icon', 'image/svg+xml', "<?xml version=\"1.0\"?>\n<svg><path/></svg>");

        $result = $this->service->fillLayout('<div>{{icon}}{{icon}}</div>', ['icon' => $icon], []);

        $this->assertSame('<div><svg><path/></svg><svg><path/></svg></div>', $result);
    }

    #[Test]
    public function fill_layout_uses_img_tag_for_other_images_and_data_uri_for_url(): void
    {
        $photo = $this->makePrimitive('photo', 'image/png', 'PNGDATA');
        $b64 = base64_encode('PNGDATA');

        $result = $this->service->fillLayout('{{pic}}|{{pic.url}}', ['pic' => $photo], []);

        $this->assertSame('<img src="data:image/png;base64,'.$b64.'">|data:image/png;base64,'.$b64, $result);
    }

    #[Test]
    public function fill_layout_escapes_values_and_leaves_unknown_tokens(): void
    {
        $result = $this->service->fillLayout('{{headline}} {{unknown}} {{unknown.url}} {{x:y}}', [], ['headline' => '<b>"A" & B</b>']);

        $this->assertSame('&lt;b&gt;&quot;A&quot; &amp; B&lt;/b&gt; {{unknown}} {{unknown.url}} {{x:y}}', $result);
    }
}
