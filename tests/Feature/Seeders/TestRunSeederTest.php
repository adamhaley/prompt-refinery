<?php

namespace Tests\Feature\Seeders;

use App\Models\Prompt;
use App\Models\TestRun;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestRunSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(TestRunSeeder::class)]
class TestRunSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_runs_with_artifacts_and_metrics(): void
    {
        Storage::fake('artifacts');

        $this->seed(DatabaseSeeder::class);

        $image = Prompt::where('slug', 'image-alt-text-generator')->firstOrFail();
        $run = $image->testRuns()->with('artifacts')->firstOrFail();

        $this->assertSame('completed', $run->status->value);
        $this->assertNotNull($run->model);
        $this->assertNotNull($run->estimated_cost);
        $this->assertTrue($run->artifacts->contains('mime_type', 'image/png'));

        $review = Prompt::where('slug', 'code-review-assistant')->firstOrFail();
        $this->assertSame(2, $review->testRuns()->count());
    }

    #[Test]
    public function it_does_not_add_runs_when_seeded_again(): void
    {
        Storage::fake('artifacts');

        $this->seed(DatabaseSeeder::class);
        $count = TestRun::count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, $count);
        $this->assertSame($count, TestRun::count());
    }
}
