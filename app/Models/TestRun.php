<?php

namespace App\Models;

use App\Enums\TestRunStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestRun extends Model
{
    protected $fillable = [
        'prompt_id',
        'prompt_version_id',
        'adapter_id',
        'style_spec_version_id',
        'model',
        'initiated_by',
        'rendered_request',
        'raw_response',
        'normalized_output',
        'status',
        'error_message',
        'latency_ms',
        'token_usage_input',
        'token_usage_output',
        'estimated_cost',
        'batch_id',
        'variant_index',
    ];

    protected function casts(): array
    {
        return [
            'status' => TestRunStatus::class,
            'rendered_request' => 'array',
            'raw_response' => 'array',
            'estimated_cost' => 'decimal:6',
        ];
    }

    /**
     * @param  Builder<TestRun>  $query
     */
    public function scopeUnfinished(Builder $query): void
    {
        $query->whereIn('status', [TestRunStatus::Pending, TestRunStatus::Running]);
    }

    public function isUnfinished(): bool
    {
        return in_array($this->status, [TestRunStatus::Pending, TestRunStatus::Running], true);
    }

    public function failUnfinished(string $message): void
    {
        $this->refresh();

        if ($this->isUnfinished()) {
            $this->update(['status' => TestRunStatus::Failed, 'error_message' => $message]);
        }
    }

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(Prompt::class);
    }

    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(PromptVersion::class);
    }

    public function styleSpecVersion(): BelongsTo
    {
        return $this->belongsTo(PromptVersion::class, 'style_spec_version_id');
    }

    public function adapter(): BelongsTo
    {
        return $this->belongsTo(Adapter::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(Artifact::class);
    }
}
