<?php

namespace Tests\Feature\Seeders;

use App\Models\Adapter;
use Database\Seeders\AdapterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(AdapterSeeder::class)]
class AdapterSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_the_mock_image_adapter(): void
    {
        $this->seed(AdapterSeeder::class);

        $adapter = Adapter::where('slug', 'mock-image-generator')->firstOrFail();

        $this->assertSame('Mock Image Generator', $adapter->name);
        $this->assertSame('image', $adapter->category->value);
        $this->assertSame('Mock', $adapter->provider);
        $this->assertSame('mock-image-1', $adapter->config['model']);
        $this->assertTrue($adapter->supports_images);
    }

    #[Test]
    public function it_assigns_the_anthropic_driver_to_the_anthropic_adapters(): void
    {
        $this->seed(AdapterSeeder::class);

        $adapters = Adapter::where('provider', 'Anthropic')->get();

        $this->assertCount(3, $adapters);
        foreach ($adapters as $adapter) {
            $this->assertSame(\App\Adapters\AnthropicDriver::class, $adapter->driver_class);
        }
    }

    #[Test]
    public function it_does_not_duplicate_adapters_when_seeded_twice(): void
    {
        $this->seed(AdapterSeeder::class);
        $this->seed(AdapterSeeder::class);

        $this->assertSame(1, Adapter::where('slug', 'mock-image-generator')->count());
    }
}
