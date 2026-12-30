<?php

namespace Tests\Feature\Migrations;

use App\Models\Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AddCurrentClaudeAdaptersMigrationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_adds_priced_models_to_an_existing_install_and_keeps_edited_ones(): void
    {
        Adapter::factory()->create(['slug' => 'anthropic-claude-opus-5-6', 'name' => 'My Opus']);

        $this->migrate();

        $this->assertSame('My Opus', Adapter::where('slug', 'anthropic-claude-opus-5-6')->sole()->name);
        $added = Adapter::where('slug', 'like', 'anthropic-%')->where('name', '!=', 'My Opus')->get();
        $this->assertCount(3, $added);
        foreach ($added as $adapter) {
            $this->assertArrayHasKey($adapter->config['model'], config('refinery.pricing'));
        }
    }

    #[Test]
    public function it_leaves_a_fresh_database_to_the_seeder(): void
    {
        $this->migrate();

        $this->assertSame(0, Adapter::count());
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_30_160000_add_current_claude_adapters.php'))->up();
    }
}
