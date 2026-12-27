<?php

namespace Tests\Feature\Filament\Resources\TestRuns\Pages;

use App\Actions\StoreArtifactAction;
use App\Filament\Resources\TestRuns\Pages\ViewTestRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

class ViewTestRunTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        config(['filesystems.artifacts_disk' => 'artifacts']);

        $this->actingAs(User::factory()->create());
    }

    public function test_image_artifact_is_previewed_inline_with_download_link(): void
    {
        $testRun = $this->createTestRun();
        $artifact = app(StoreArtifactAction::class)(
            $testRun,
            'diagram.svg',
            'image/svg+xml',
            '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect id="inline-marker" width="10" height="10"/></svg>',
        );

        Livewire::test(ViewTestRun::class, ['record' => $testRun->getRouteKey()])
            ->assertOk()
            ->assertSee('Artifacts')
            ->assertSee('diagram.svg')
            ->assertSee('image/svg+xml')
            ->assertSee(substr($artifact->checksum, 0, 12))
            ->assertSeeHtml('<img')
            ->assertSeeHtml('src="'.e(route('artifacts.show', $artifact)).'"')
            ->assertSeeHtml('href="'.e(route('artifacts.download', $artifact)).'"')
            ->assertDontSeeHtml('id="inline-marker"');
    }

    public function test_html_artifact_contents_are_escaped(): void
    {
        $testRun = $this->createTestRun();
        $artifact = app(StoreArtifactAction::class)(
            $testRun,
            'page.html',
            'text/html',
            '<p>Hello</p><script>alert("xss")</script>',
        );

        Livewire::test(ViewTestRun::class, ['record' => $testRun->getRouteKey()])
            ->assertOk()
            ->assertSeeHtml(e('<script>alert("xss")</script>'))
            ->assertDontSeeHtml('<script>alert("xss")</script>')
            ->assertSeeHtml('href="'.e(route('artifacts.download', $artifact)).'"');
    }

    public function test_large_text_artifact_preview_is_truncated(): void
    {
        $testRun = $this->createTestRun();
        app(StoreArtifactAction::class)(
            $testRun,
            'big.txt',
            'text/plain',
            str_repeat('a', 100 * 1024).'TAIL-MARKER',
        );

        Livewire::test(ViewTestRun::class, ['record' => $testRun->getRouteKey()])
            ->assertOk()
            ->assertSee('Preview truncated')
            ->assertDontSee('TAIL-MARKER');
    }

    public function test_run_without_artifacts_does_not_show_artifacts_section(): void
    {
        $testRun = $this->createTestRun();

        Livewire::test(ViewTestRun::class, ['record' => $testRun->getRouteKey()])
            ->assertOk()
            ->assertDontSee('Artifacts');
    }

    public function test_model_and_cost_are_shown(): void
    {
        $testRun = $this->createTestRun([
            'model' => 'view-model-z',
            'estimated_cost' => 0.004200,
            'token_usage_input' => 12345,
        ]);

        Livewire::test(ViewTestRun::class, ['record' => $testRun->getRouteKey()])
            ->assertOk()
            ->assertSee('view-model-z')
            ->assertSee('$0.004200')
            ->assertSee('12,345');
    }
}
