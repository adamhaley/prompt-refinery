<?php

namespace Database\Factories;

use App\Enums\AdapterCategory;
use App\Models\Adapter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Adapter>
 */
class AdapterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Mock Adapter',
            'slug' => 'mock-'.fake()->unique()->slug(2),
            'category' => AdapterCategory::Chat,
            'provider' => 'Mock',
            'is_active' => true,
        ];
    }
}
