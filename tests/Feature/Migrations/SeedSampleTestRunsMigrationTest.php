<?php

namespace Tests\Feature\Migrations;

use App\Models\Prompt;
use App\Models\TestRun;
use App\Models\User;
use Database\Seeders\AdapterSeeder;
use Database\Seeders\PromptSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SeedSampleTestRunsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_27_232833_seed_sample_test_runs.php'))->up();
    }

    private function seedWithoutRuns(): void
    {
        User::factory()->create(['email' => 'test@example.com']);
        $this->seed([AdapterSeeder::class, PromptSeeder::class]);
    }

    #[Test]
    public function it_seeds_sample_test_runs(): void
    {
        Storage::fake('artifacts');
        $this->seedWithoutRuns();
        $this->assertSame(0, TestRun::count());

        $this->runMigration();

        $run = Prompt::where('slug', 'image-alt-text-generator')->firstOrFail()
            ->testRuns()->with('artifacts')->firstOrFail();
        $this->assertSame('completed', $run->status->value);
        $this->assertNotNull($run->model);
        $this->assertNotNull($run->estimated_cost);
        $this->assertTrue($run->artifacts->contains('mime_type', 'image/png'));
        $this->assertSame(2, Prompt::where('slug', 'code-review-assistant')->firstOrFail()->testRuns()->count());
    }

    #[Test]
    public function it_adds_no_runs_when_run_again(): void
    {
        Storage::fake('artifacts');
        $this->seedWithoutRuns();

        $this->runMigration();
        $count = TestRun::count();
        $this->runMigration();

        $this->assertSame(3, $count);
        $this->assertSame($count, TestRun::count());
    }

    #[Test]
    public function it_does_nothing_without_users(): void
    {
        Storage::fake('artifacts');
        $this->seedWithoutRuns();
        User::query()->delete();

        $this->runMigration();

        $this->assertSame(0, TestRun::count());
    }
}
