<?php

namespace App\Models;

use Database\Factories\PromptReferenceImageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PromptReferenceImage extends Model
{
    /** @use HasFactory<PromptReferenceImageFactory> */
    use HasFactory;

    protected $fillable = [
        'prompt_version_id',
        'disk',
        'path',
        'filename',
        'mime_type',
        'size_bytes',
        'position',
        'caption',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'position' => 'integer',
        ];
    }

    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(PromptVersion::class);
    }

    public function contents(): string
    {
        return Storage::disk($this->disk)->get($this->path);
    }
}
