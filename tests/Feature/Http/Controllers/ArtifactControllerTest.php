<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\ArtifactController;
use App\Models\Artifact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(ArtifactController::class)]
class ArtifactControllerTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
    }

    private function makeArtifact(): Artifact
    {
        $artifact = Artifact::factory()->create([
            'test_run_id' => $this->createTestRun()->id,
            'path' => 'test-runs/1/logo.svg',
            'filename' => 'logo.svg',
            'mime_type' => 'image/svg+xml',
        ]);
        Storage::disk('artifacts')->put($artifact->path, '<svg xmlns="http://www.w3.org/2000/svg"/>');

        return $artifact;
    }

    #[Test]
    public function it_redirects_guests_to_login_when_showing(): void
    {
        $artifact = $this->makeArtifact();

        $this->get(route('artifacts.show', $artifact))->assertRedirect(route('login'));
    }

    #[Test]
    public function it_redirects_guests_to_login_when_downloading(): void
    {
        $artifact = $this->makeArtifact();

        $this->get(route('artifacts.download', $artifact))->assertRedirect(route('login'));
    }

    #[Test]
    public function it_shows_the_file_inline_with_safe_headers(): void
    {
        $artifact = $this->makeArtifact();

        $response = $this->actingAs(User::factory()->create())->get(route('artifacts.show', $artifact));

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Security-Policy', 'sandbox')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    #[Test]
    public function it_downloads_the_file_as_an_attachment(): void
    {
        $artifact = $this->makeArtifact();

        $response = $this->actingAs(User::factory()->create())->get(route('artifacts.download', $artifact));

        $response->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('logo.svg', $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function it_returns_404_for_a_missing_artifact(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('artifacts.show', 99999))
            ->assertNotFound();
    }
}
