<?php

namespace App\Models;

use App\Enums\PrimitiveStatus;
use Database\Factories\PrimitiveFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Primitive extends Model
{
    /** @use HasFactory<PrimitiveFactory> */
    use HasFactory;

    protected $fillable = [
        'primitive_type_id',
        'name',
        'source_artifact_id',
        'artifact_id',
        'test_run_id',
        'prompt_version_id',
        'style_spec_version_id',
        'composite_id',
        'adapter_id',
        'tags',
        'post_processing_applied',
        'status',
        'promoted_by',
        'retired_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'post_processing_applied' => 'array',
            'status' => PrimitiveStatus::class,
            'retired_at' => 'datetime',
        ];
    }

    public function primitiveType(): BelongsTo
    {
        return $this->belongsTo(PrimitiveType::class);
    }

    public function sourceArtifact(): BelongsTo
    {
        return $this->belongsTo(Artifact::class, 'source_artifact_id');
    }

    public function artifact(): BelongsTo
    {
        return $this->belongsTo(Artifact::class);
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(PromptVersion::class);
    }

    public function styleSpecVersion(): BelongsTo
    {
        return $this->belongsTo(PromptVersion::class, 'style_spec_version_id');
    }

    public function composite(): BelongsTo
    {
        return $this->belongsTo(Composite::class);
    }

    public function adapter(): BelongsTo
    {
        return $this->belongsTo(Adapter::class);
    }

    public function promoter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'promoted_by');
    }

    /**
     * @param  Builder<Primitive>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', PrimitiveStatus::Active);
    }
}
