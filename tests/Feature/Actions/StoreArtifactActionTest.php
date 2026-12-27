<?php

namespace Tests\Feature\Actions;

use App\Actions\StoreArtifactAction;
use App\Models\Artifact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\CreatesTestRuns;
use Tests\TestCase;

#[CoversClass(StoreArtifactAction::class)]
class StoreArtifactActionTest extends TestCase
{
    use CreatesTestRuns;
    use RefreshDatabase;

    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('artifacts');
        config(['filesystems.artifacts_disk' => 'artifacts']);
    }

    #[Test]
    public function it_writes_the_file_at_the_recorded_path(): void
    {
        $testRun = $this->createTestRun();

        $artifact = app(StoreArtifactAction::class)($testRun, 'output.txt', 'text/plain', 'hello');

        $this->assertSame('artifacts', $artifact->disk);
        $this->assertStringStartsWith("test-runs/{$testRun->id}/", $artifact->path);
        $this->assertStringEndsWith('-output.txt', $artifact->path);
        Storage::disk('artifacts')->assertExists($artifact->path);
        $this->assertSame('hello', $artifact->contents());
        $this->assertTrue($artifact->isText());
        $this->assertFalse($artifact->isImage());
    }

    #[Test]
    public function it_records_size_and_checksum(): void
    {
        $artifact = app(StoreArtifactAction::class)($this->createTestRun(), 'a.json', 'application/json', '{"a":1}');

        $this->assertSame(7, $artifact->size_bytes);
        $this->assertSame(hash('sha256', '{"a":1}'), $artifact->checksum);
        $this->assertTrue($artifact->isText());
    }

    #[Test]
    public function it_records_png_dimensions(): void
    {
        $artifact = app(StoreArtifactAction::class)(
            $this->createTestRun(),
            'pixel.png',
            'image/png',
            base64_decode(self::PNG_BASE64),
        );

        $this->assertSame(1, $artifact->width);
        $this->assertSame(1, $artifact->height);
        $this->assertTrue($artifact->isImage());
    }

    #[Test]
    public function it_leaves_dimensions_null_for_svg(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>';

        $artifact = app(StoreArtifactAction::class)($this->createTestRun(), 'logo.svg', 'image/svg+xml', $svg);

        $this->assertNull($artifact->width);
        $this->assertNull($artifact->height);
    }

    #[Test]
    public function it_sanitises_the_filename(): void
    {
        $testRun = $this->createTestRun();

        $artifact = app(StoreArtifactAction::class)($testRun, '../../etc/passwd', 'text/plain', 'x');

        $this->assertSame('passwd', $artifact->filename);
        $this->assertStringNotContainsString('..', $artifact->path);
        $this->assertStringStartsWith("test-runs/{$testRun->id}/", $artifact->path);
        $this->assertStringEndsWith('-passwd', $artifact->path);
    }

    #[Test]
    public function it_deletes_artifacts_with_the_test_run(): void
    {
        $testRun = $this->createTestRun();
        app(StoreArtifactAction::class)($testRun, 'a.txt', 'text/plain', 'a');

        $testRun->delete();

        $this->assertSame(0, Artifact::count());
    }

    #[Test]
    public function it_exposes_artifacts_through_the_test_run(): void
    {
        $testRun = $this->createTestRun();
        $first = app(StoreArtifactAction::class)($testRun, 'a.txt', 'text/plain', 'a');
        $second = app(StoreArtifactAction::class)($testRun, 'b.txt', 'text/plain', 'b');

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $testRun->artifacts()->pluck('id')->all(),
        );
        $this->assertTrue($first->testRun->is($testRun));
    }
}
