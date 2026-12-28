<?php

namespace App\Models;

use App\Enums\BackgroundRule;
use Database\Factories\PrimitiveTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrimitiveType extends Model
{
    /** @use HasFactory<PrimitiveTypeFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'layer',
        'allowed_mime_types',
        'aspect_ratio',
        'min_width',
        'max_width',
        'min_height',
        'max_height',
        'max_file_bytes',
        'background_rule',
        'post_processing_steps',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'allowed_mime_types' => 'array',
            'post_processing_steps' => 'array',
            'background_rule' => BackgroundRule::class,
            'layer' => 'integer',
        ];
    }

    public function primitives(): HasMany
    {
        return $this->hasMany(Primitive::class);
    }
}
