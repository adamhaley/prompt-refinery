<?php

namespace App\Actions;

use App\Enums\CompositeStatus;
use App\Enums\PrimitiveStatus;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use App\Services\PrimitiveContractService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromoteCompositeAction
{
    public function __construct(
        private readonly PrimitiveContractService $contractService,
        private readonly StoreArtifactAction $storeArtifact,
    ) {}

    /**
     * @param  list<string>  $tags
     *
     * @throws ValidationException
     */
    public function __invoke(Composite $composite, PrimitiveType $type, string $name, array $tags, User $promoter): Primitive
    {
        $render = $composite->renderArtifact;

        if ($composite->status !== CompositeStatus::Rendered || $render === null) {
            throw ValidationException::withMessages(['composite' => 'Only rendered composites can be promoted.']);
        }

        $highestBoundLayer = collect($composite->boundPrimitives())
            ->map(fn (Primitive $primitive): int => (int) $primitive->primitiveType->layer)
            ->max();

        if ($highestBoundLayer !== null && $type->layer <= $highestBoundLayer) {
            throw ValidationException::withMessages(['composite' => 'A composite must be promoted to a higher layer than its primitives.']);
        }

        $result = $this->contractService->process($type, $render->mime_type, $render->contents());

        if (! $result->passes) {
            throw ValidationException::withMessages(['composite' => $result->failures]);
        }

        $testRun = $composite->testRun;

        return DB::transaction(function () use ($composite, $render, $type, $name, $tags, $promoter, $result, $testRun): Primitive {
            $processed = ($this->storeArtifact)($testRun, $render->filename, $render->mime_type, $result->contents);

            return Primitive::create([
                'primitive_type_id' => $type->id,
                'name' => $name,
                'source_artifact_id' => $render->id,
                'artifact_id' => $processed->id,
                'composite_id' => $composite->id,
                'test_run_id' => $testRun->id,
                'prompt_version_id' => $testRun->prompt_version_id,
                'style_spec_version_id' => $testRun->style_spec_version_id,
                'adapter_id' => $testRun->adapter_id,
                'tags' => $tags,
                'post_processing_applied' => $result->appliedSteps,
                'status' => PrimitiveStatus::Active,
                'promoted_by' => $promoter->id,
            ]);
        });
    }
}
