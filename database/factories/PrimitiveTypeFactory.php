<?php

namespace Database\Factories;

use App\Enums\BackgroundRule;
use App\Models\PrimitiveType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PrimitiveType>
 */
class PrimitiveTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'SVG icon',
            'slug' => 'svg-icon-'.Str::lower(Str::random(8)),
            'description' => 'A square SVG icon.',
            'layer' => 1,
            'allowed_mime_types' => ['image/svg+xml'],
            'aspect_ratio' => '1:1',
            'min_width' => 16,
            'max_width' => 1024,
            'min_height' => 16,
            'max_height' => 1024,
            'max_file_bytes' => 51200,
            'background_rule' => BackgroundRule::Transparent,
            'post_processing_steps' => ['sanitize_svg'],
        ];
    }
}
