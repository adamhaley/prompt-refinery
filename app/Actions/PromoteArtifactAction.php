<?php

namespace App\Actions;

use App\Enums\ArtifactReviewStatus;
use App\Enums\PrimitiveStatus;
use App\Models\Artifact;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\User;
use App\Services\PrimitiveContractService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PromoteArtifactAction
{
    public function __construct(
        private readonly PrimitiveContractService $contractService,
        private readonly StoreArtifactAction $storeArtifact,
        private readonly ReviewArtifactAction $reviewArtifact,
    ) {}

    /**
     * @param  list<string>  $tags
     *
     * @throws ValidationException
     */
    public function __invoke(Artifact $artifact, PrimitiveType $type, string $name, array $tags, User $promoter): Primitive
    {
        if ($artifact->review_status === ArtifactReviewStatus::Rejected) {
            throw ValidationException::withMessages(['artifact' => 'Rejected artifacts cannot be promoted.']);
        }

        $result = $this->contractService->process($type, $artifact->mime_type, $artifact->contents());

        if (! $result->passes) {
            throw ValidationException::withMessages(['artifact' => $result->failures]);
        }

        $testRun = $artifact->testRun;

        return DB::transaction(function () use ($artifact, $type, $name, $tags, $promoter, $result, $testRun): Primitive {
            $processed = ($this->storeArtifact)($testRun, $artifact->filename, $artifact->mime_type, $result->contents);

            $primitive = Primitive::create([
                'primitive_type_id' => $type->id,
                'name' => $name,
                'source_artifact_id' => $artifact->id,
                'artifact_id' => $processed->id,
                'test_run_id' => $testRun->id,
                'prompt_version_id' => $testRun->prompt_version_id,
                'style_spec_version_id' => $testRun->style_spec_version_id,
                'adapter_id' => $testRun->adapter_id,
                'tags' => $tags,
                'post_processing_applied' => $result->appliedSteps,
                'status' => PrimitiveStatus::Active,
                'promoted_by' => $promoter->id,
            ]);

            ($this->reviewArtifact)($artifact, ArtifactReviewStatus::Approved, $promoter);

            return $primitive;
        });
    }
}
