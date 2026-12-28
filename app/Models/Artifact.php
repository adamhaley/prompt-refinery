<?php

namespace App\Models;

use App\Enums\ArtifactReviewStatus;
use Database\Factories\ArtifactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Artifact extends Model
{
    /** @use HasFactory<ArtifactFactory> */
    use HasFactory;

    protected $fillable = [
        'test_run_id',
        'disk',
        'path',
        'filename',
        'mime_type',
        'size_bytes',
        'checksum',
        'width',
        'height',
        'review_status',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'review_status' => ArtifactReviewStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function isText(): bool
    {
        return str_starts_with($this->mime_type, 'text/') || $this->mime_type === 'application/json';
    }

    public function contents(): string
    {
        return Storage::disk($this->disk)->get($this->path);
    }
}
