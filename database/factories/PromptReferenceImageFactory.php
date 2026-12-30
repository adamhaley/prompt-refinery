<?php

namespace Database\Factories;

use App\Models\PromptReferenceImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PromptReferenceImage>
 */
class PromptReferenceImageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'disk' => 'artifacts',
            'path' => 'reference-images/'.Str::uuid().'-reference.png',
            'filename' => 'reference.png',
            'mime_type' => 'image/png',
            'size_bytes' => fake()->numberBetween(100, 100000),
            'position' => 0,
            'caption' => null,
        ];
    }
}
