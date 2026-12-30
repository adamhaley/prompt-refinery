<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\PromptReferenceImageController;
use App\Models\PromptReferenceImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(PromptReferenceImageController::class)]
class PromptReferenceImageControllerTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
    }

    private function makeReferenceImage(): PromptReferenceImage
    {
        $image = PromptReferenceImage::factory()->create([
            'prompt_version_id' => $this->createPromptVersion()->id,
            'path' => 'reference-images/style.png',
            'filename' => 'style.png',
            'mime_type' => 'image/png',
        ]);
        Storage::disk('artifacts')->put($image->path, 'png-bytes');

        return $image;
    }

    #[Test]
    public function it_redirects_guests_to_login(): void
    {
        $image = $this->makeReferenceImage();

        $this->get(route('reference-images.show', $image))->assertRedirect(route('login'));
    }

    #[Test]
    public function it_shows_the_file_inline_with_safe_headers(): void
    {
        $image = $this->makeReferenceImage();

        $response = $this->actingAs(User::factory()->create())->get(route('reference-images.show', $image));

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Security-Policy', 'sandbox')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame('png-bytes', $response->streamedContent());
    }

    #[Test]
    public function it_reads_contents_from_storage(): void
    {
        $image = $this->makeReferenceImage();

        $this->assertSame('png-bytes', $image->contents());
    }

    #[Test]
    public function it_returns_404_for_a_missing_reference_image(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('reference-images.show', 99999))
            ->assertNotFound();
    }
}
