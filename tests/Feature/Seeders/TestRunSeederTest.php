<?php

namespace Tests\Feature\Seeders;

use App\Models\Prompt;
use App\Models\TestRun;
use App\Models\User;
use Database\Seeders\AdapterSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PromptSeeder;
use Database\Seeders\TestRunSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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

    #[Test]
    public function it_falls_back_to_the_lowest_id_user_when_the_default_user_is_missing(): void
    {
        Storage::fake('artifacts');

        $first = User::factory()->create(['email' => 'test@example.com']);
        $this->seed([AdapterSeeder::class, PromptSeeder::class]);
        $second = User::factory()->create();
        $first->update(['email' => 'admin@preview.test']);

        $this->seed(TestRunSeeder::class);

        $this->assertSame(3, TestRun::count());
        $this->assertSame([$first->id], TestRun::pluck('initiated_by')->unique()->all());
        $this->assertNotSame($second->id, TestRun::first()->initiated_by);
    }

    #[Test]
    public function it_creates_no_runs_when_there_are_no_users(): void
    {
        Storage::fake('artifacts');

        User::factory()->create(['email' => 'test@example.com']);
        $this->seed([AdapterSeeder::class, PromptSeeder::class]);
        Schema::disableForeignKeyConstraints();
        User::query()->delete();
        Schema::enableForeignKeyConstraints();

        $this->seed(TestRunSeeder::class);

        $this->assertSame(0, TestRun::count());
    }
}
