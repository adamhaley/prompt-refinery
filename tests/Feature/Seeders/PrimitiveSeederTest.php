<?php

namespace Tests\Feature\Seeders;

use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use Database\Seeders\AdapterSeeder;
use Database\Seeders\PrimitiveSeeder;
use Database\Seeders\PromptSeeder;
use Database\Seeders\TestRunSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(PrimitiveSeeder::class)]
class PrimitiveSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_the_type_and_a_sample_primitive(): void
    {
        Storage::fake('artifacts');
        User::factory()->create(['email' => 'test@example.com']);
        $this->seed([AdapterSeeder::class, PromptSeeder::class, TestRunSeeder::class]);

        $this->seed(PrimitiveSeeder::class);

        $type = PrimitiveType::where('slug', 'svg-icon')->firstOrFail();
        $this->assertSame(1, $type->primitives()->active()->count());
        $this->assertSame('Sample code icon', $type->primitives()->firstOrFail()->name);
    }

    #[Test]
    public function it_creates_no_duplicates_when_run_twice(): void
    {
        Storage::fake('artifacts');
        User::factory()->create(['email' => 'test@example.com']);
        $this->seed([AdapterSeeder::class, PromptSeeder::class, TestRunSeeder::class]);

        $this->seed(PrimitiveSeeder::class);
        $this->seed(PrimitiveSeeder::class);

        $this->assertSame(1, PrimitiveType::where('slug', 'svg-icon')->count());
        $this->assertSame(1, Primitive::count());
    }

    #[Test]
    public function it_creates_only_the_type_when_there_are_no_artifacts(): void
    {
        User::factory()->create(['email' => 'test@example.com']);

        $this->seed(PrimitiveSeeder::class);

        $this->assertSame(1, PrimitiveType::where('slug', 'svg-icon')->count());
        $this->assertSame(0, Primitive::count());
    }
}
