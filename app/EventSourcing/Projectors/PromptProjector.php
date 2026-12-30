<?php

namespace App\EventSourcing\Projectors;

use App\Enums\PromptStatus;
use App\EventSourcing\Events\PromptArchived;
use App\EventSourcing\Events\PromptBranchCreated;
use App\EventSourcing\Events\PromptCreated;
use App\EventSourcing\Events\PromptMetadataUpdated;
use App\EventSourcing\Events\PromptReactivated;
use App\EventSourcing\Events\PromptVersionCreated;
use App\EventSourcing\Events\PromptVersionRestored;
use App\Models\Prompt;
use App\Models\PromptBranch;
use App\Models\PromptCategory;
use App\Models\PromptReferenceImage;
use App\Models\PromptVersion;
use Spatie\EventSourcing\EventHandlers\Projectors\Projector;

class PromptProjector extends Projector
{
    public function onPromptCreated(PromptCreated $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        Prompt::create([
            'id' => $aggregateUuid,
            'name' => $event->name,
            'slug' => $event->slug,
            'summary' => $event->summary,
            'kind' => $event->kind,
            'status' => PromptStatus::Draft,
            'current_version_id' => $event->initialVersionId,
            'created_by' => $event->createdBy,
            'updated_by' => $event->createdBy,
        ]);

        foreach ($event->categories as $category) {
            PromptCategory::create([
                'prompt_id' => $aggregateUuid,
                'category' => $category,
            ]);
        }

        PromptVersion::create([
            'id' => $event->initialVersionId,
            'prompt_id' => $aggregateUuid,
            'version_number' => 1,
            'branch_name' => 'main',
            'parent_version_id' => null,
            'title' => $event->initialTitle,
            'system_prompt' => $event->systemPrompt,
            'user_prompt_template' => $event->userPromptTemplate,
            'developer_prompt' => $event->developerPrompt,
            'style_spec_version_id' => $event->styleSpecVersionId,
            'notes' => $event->notes ?? 'Initial version',
            'is_restored' => false,
            'created_by' => $event->createdBy,
            'created_at' => now(),
        ]);

        $this->createReferenceImages($event->initialVersionId, $event->referenceImages);

        PromptBranch::create([
            'prompt_id' => $aggregateUuid,
            'name' => 'main',
            'base_version_id' => $event->initialVersionId,
            'created_by' => $event->createdBy,
        ]);
    }

    public function onPromptVersionCreated(PromptVersionCreated $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        PromptVersion::create([
            'id' => $event->versionId,
            'prompt_id' => $aggregateUuid,
            'version_number' => $event->versionNumber,
            'branch_name' => $event->branchName,
            'parent_version_id' => $event->parentVersionId,
            'title' => $event->title,
            'system_prompt' => $event->systemPrompt,
            'user_prompt_template' => $event->userPromptTemplate,
            'developer_prompt' => $event->developerPrompt,
            'style_spec_version_id' => $event->styleSpecVersionId,
            'notes' => $event->notes,
            'is_restored' => false,
            'created_by' => $event->createdBy,
            'created_at' => now(),
        ]);

        $this->createReferenceImages($event->versionId, $event->referenceImages);

        Prompt::where('id', $aggregateUuid)->update([
            'current_version_id' => $event->versionId,
            'updated_by' => $event->createdBy,
        ]);
    }

    public function onPromptVersionRestored(PromptVersionRestored $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        PromptVersion::create([
            'id' => $event->newVersionId,
            'prompt_id' => $aggregateUuid,
            'version_number' => $event->newVersionNumber,
            'branch_name' => $event->branchName,
            'parent_version_id' => $event->restoredFromVersionId,
            'title' => $event->title,
            'system_prompt' => $event->systemPrompt,
            'user_prompt_template' => $event->userPromptTemplate,
            'developer_prompt' => $event->developerPrompt,
            'style_spec_version_id' => PromptVersion::query()->whereKey($event->restoredFromVersionId)->value('style_spec_version_id'),
            'notes' => $event->notes,
            'is_restored' => true,
            'restored_from_version_id' => $event->restoredFromVersionId,
            'created_by' => $event->restoredBy,
            'created_at' => now(),
        ]);

        PromptReferenceImage::query()
            ->where('prompt_version_id', $event->restoredFromVersionId)
            ->orderBy('position')
            ->get()
            ->each(fn (PromptReferenceImage $image) => $image->replicate()->fill([
                'prompt_version_id' => $event->newVersionId,
            ])->save());

        Prompt::where('id', $aggregateUuid)->update([
            'current_version_id' => $event->newVersionId,
            'updated_by' => $event->restoredBy,
        ]);
    }

    public function onPromptBranchCreated(PromptBranchCreated $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        PromptBranch::create([
            'prompt_id' => $aggregateUuid,
            'name' => $event->branchName,
            'base_version_id' => $event->baseVersionId,
            'created_by' => $event->createdBy,
        ]);
    }

    public function onPromptMetadataUpdated(PromptMetadataUpdated $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        Prompt::where('id', $aggregateUuid)->update([
            'name' => $event->name,
            'slug' => $event->slug,
            'summary' => $event->summary,
            'updated_by' => $event->updatedBy,
        ]);

        PromptCategory::where('prompt_id', $aggregateUuid)->delete();

        foreach ($event->categories as $category) {
            PromptCategory::create([
                'prompt_id' => $aggregateUuid,
                'category' => $category,
            ]);
        }
    }

    public function onPromptArchived(PromptArchived $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        Prompt::where('id', $aggregateUuid)->update([
            'status' => PromptStatus::Archived,
            'updated_by' => $event->archivedBy,
        ]);
    }

    public function onPromptReactivated(PromptReactivated $event): void
    {
        $aggregateUuid = $event->aggregateRootUuid();

        Prompt::where('id', $aggregateUuid)->update([
            'status' => PromptStatus::Active,
            'updated_by' => $event->reactivatedBy,
        ]);
    }

    /**
     * @param  array<int, array{disk: string, path: string, filename: string, mime_type: string, size_bytes: int, caption?: ?string}>  $referenceImages
     */
    private function createReferenceImages(string $versionId, array $referenceImages): void
    {
        foreach (array_values($referenceImages) as $position => $image) {
            PromptReferenceImage::create([
                'prompt_version_id' => $versionId,
                'disk' => $image['disk'],
                'path' => $image['path'],
                'filename' => $image['filename'],
                'mime_type' => $image['mime_type'],
                'size_bytes' => $image['size_bytes'],
                'position' => $position,
                'caption' => $image['caption'] ?? null,
            ]);
        }
    }
}
