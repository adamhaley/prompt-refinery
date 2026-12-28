<?php

namespace App\Actions;

use App\Enums\ArtifactReviewStatus;
use App\Models\Artifact;
use App\Models\User;

class ReviewArtifactAction
{
    public function __invoke(Artifact $artifact, ArtifactReviewStatus $status, User $reviewer): Artifact
    {
        $isPending = $status === ArtifactReviewStatus::Pending;

        $artifact->update([
            'review_status' => $status,
            'reviewed_by' => $isPending ? null : $reviewer->id,
            'reviewed_at' => $isPending ? null : now(),
        ]);

        return $artifact->fresh();
    }
}
