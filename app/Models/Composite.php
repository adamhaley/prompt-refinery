<?php

namespace App\Models;

use App\Enums\CompositeStatus;
use Database\Factories\CompositeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Composite extends Model
{
    /** @use HasFactory<CompositeFactory> */
    use HasFactory;

    protected $fillable = [
        'test_run_id',
        'layout_prompt_version_id',
        'layout_artifact_id',
        'render_artifact_id',
        'bindings',
        'values',
        'width',
        'height',
        'parent_composite_id',
        'status',
        'error_message',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bindings' => 'array',
            'values' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'status' => CompositeStatus::class,
        ];
    }

    public function isUnfinished(): bool
    {
        return $this->status === CompositeStatus::Pending;
    }

    public function failUnfinished(string $message): void
    {
        $this->refresh();

        if ($this->isUnfinished()) {
            $this->update(['status' => CompositeStatus::Failed, 'error_message' => $message]);
        }
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function layoutPromptVersion(): BelongsTo
    {
        return $this->belongsTo(PromptVersion::class, 'layout_prompt_version_id');
    }

    public function layoutArtifact(): BelongsTo
    {
        return $this->belongsTo(Artifact::class, 'layout_artifact_id');
    }

    public function renderArtifact(): BelongsTo
    {
        return $this->belongsTo(Artifact::class, 'render_artifact_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Composite::class, 'parent_composite_id');
    }

    public function primitives(): HasMany
    {
        return $this->hasMany(Primitive::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The bound primitives keyed by slot name, in binding order.
     *
     * @return array<string, Primitive>
     */
    public function boundPrimitives(): array
    {
        $bindings = $this->bindings ?? [];

        $primitives = Primitive::query()
            ->with(['primitiveType', 'artifact'])
            ->whereIn('id', array_values($bindings))
            ->get()
            ->keyBy('id');

        $bound = [];

        foreach ($bindings as $slot => $primitiveId) {
            if ($primitives->has($primitiveId)) {
                $bound[$slot] = $primitives->get($primitiveId);
            }
        }

        return $bound;
    }
}
