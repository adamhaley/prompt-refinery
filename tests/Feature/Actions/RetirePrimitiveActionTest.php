<?php

namespace Tests\Feature\Actions;

use App\Actions\RetirePrimitiveAction;
use App\Enums\PrimitiveStatus;
use App\Models\Primitive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetirePrimitiveActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_retires_without_deleting(): void
    {
        $primitive = Primitive::factory()->create();

        $result = app(RetirePrimitiveAction::class)($primitive);

        $this->assertSame(PrimitiveStatus::Retired, $result->status);
        $this->assertNotNull($result->retired_at);
        $this->assertDatabaseHas('primitives', ['id' => $primitive->id, 'status' => 'retired']);
    }
}
