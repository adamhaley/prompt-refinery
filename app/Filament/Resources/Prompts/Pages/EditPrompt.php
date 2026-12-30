<?php

namespace App\Filament\Resources\Prompts\Pages;

use App\Enums\PromptKind;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\Filament\Resources\Prompts\PromptResource;
use App\Models\Prompt;
use App\Models\PromptReferenceImage;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class EditPrompt extends EditRecord
{
    protected static string $resource = PromptResource::class;

    public function getTitle(): string
    {
        return 'Add New Version';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View Prompt')
                ->url(fn () => PromptResource::getUrl('view', ['record' => $this->record]))
                ->color('gray'),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Save New Version');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Prompt $prompt */
        $prompt = $this->record;
        $currentVersion = $prompt->currentVersion;

        if ($currentVersion) {
            $data['title'] = $currentVersion->title;
            $data['system_prompt'] = $currentVersion->system_prompt;
            $data['user_prompt_template'] = $currentVersion->user_prompt_template;
            $data['developer_prompt'] = $currentVersion->developer_prompt;
            $data['notes'] = null;
            $data['_branch'] = $currentVersion->branch_name;
            $data['style_spec_version_id'] = $currentVersion->style_spec_version_id;
        }

        $data['categories'] = $prompt->categories
            ->pluck('category')
            ->map(fn ($c) => is_string($c) ? $c : $c->value)
            ->toArray();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Prompt $prompt */
        $prompt = $record;
        $userId = auth()->id();

        $branchName = $data['_branch'] ?? $prompt->currentVersion?->branch_name ?? 'main';

        $latestOnBranch = $prompt->versions()
            ->where('branch_name', $branchName)
            ->latest('created_at')
            ->first();

        $parentVersionId = $latestOnBranch?->id ?? $prompt->current_version_id;

        Model::unguarded(fn () => PromptAggregate::retrieve($prompt->id)
            ->addVersion(
                branchName: $branchName,
                parentVersionId: $parentVersionId,
                createdBy: $userId,
                title: $data['title'] ?? null,
                systemPrompt: $data['system_prompt'] ?? null,
                userPromptTemplate: $data['user_prompt_template'] ?? null,
                developerPrompt: $data['developer_prompt'] ?? null,
                notes: $data['notes'] ?? null,
                referenceImages: $this->referenceImageEntries($prompt, $data['reference_images'] ?? []),
                styleSpecVersionId: $prompt->kind === PromptKind::Generation ? ($data['style_spec_version_id'] ?? null) : null,
            )
            ->persist());

        if ($data['name'] !== $prompt->name || $data['slug'] !== $prompt->slug) {
            PromptAggregate::retrieve($prompt->id)
                ->updateMetadata(
                    name: $data['name'],
                    slug: $data['slug'],
                    summary: $data['summary'] ?? null,
                    categories: $data['categories'] ?? [],
                    updatedBy: $userId,
                )
                ->persist();
        }

        Notification::make()
            ->title('New version saved')
            ->success()
            ->send();

        return $prompt->fresh();
    }

    /**
     * Uploaded paths become new entries; with no upload the current version's images carry over.
     *
     * @param  array<int, string>  $paths
     * @return array<int, array{disk: string, path: string, filename: string, mime_type: string, size_bytes: int, caption: ?string}>
     */
    private function referenceImageEntries(Prompt $prompt, array $paths): array
    {
        if ($prompt->kind !== PromptKind::StyleSpec) {
            return [];
        }

        if ($paths === []) {
            return $prompt->currentVersion?->referenceImages
                ->map(fn (PromptReferenceImage $image): array => [
                    'disk' => $image->disk,
                    'path' => $image->path,
                    'filename' => $image->filename,
                    'mime_type' => $image->mime_type,
                    'size_bytes' => $image->size_bytes,
                    'caption' => $image->caption,
                ])
                ->all() ?? [];
        }

        $disk = Storage::disk('artifacts');

        return collect($paths)
            ->values()
            ->map(fn (string $path): array => [
                'disk' => 'artifacts',
                'path' => $path,
                'filename' => basename($path),
                'mime_type' => (string) $disk->mimeType($path),
                'size_bytes' => (int) $disk->size($path),
                'caption' => null,
            ])
            ->all();
    }

    protected function getRedirectUrl(): string
    {
        return PromptResource::getUrl('view', ['record' => $this->record]);
    }
}
