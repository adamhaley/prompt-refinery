<?php

namespace App\Filament\Resources\Prompts\Pages;

use App\Enums\PromptKind;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\Filament\Resources\Prompts\PromptResource;
use App\Models\Prompt;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CreatePrompt extends CreateRecord
{
    protected static string $resource = PromptResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $promptId = (string) Str::uuid();
        $userId = auth()->id();
        $kind = PromptKind::tryFrom((string) ($data['kind'] ?? '')) ?? PromptKind::Generation;

        Model::unguarded(fn () => PromptAggregate::retrieve($promptId)->create(
            name: $data['name'],
            slug: $data['slug'],
            summary: $data['summary'] ?? null,
            categories: $data['categories'] ?? [],
            createdBy: $userId,
            title: $data['title'] ?? null,
            systemPrompt: $data['system_prompt'] ?? null,
            userPromptTemplate: $data['user_prompt_template'] ?? null,
            developerPrompt: $data['developer_prompt'] ?? null,
            notes: $data['notes'] ?? null,
            kind: $kind->value,
            referenceImages: $kind === PromptKind::StyleSpec ? $this->referenceImageEntries($data['reference_images'] ?? []) : [],
            styleSpecVersionId: $kind === PromptKind::Generation ? ($data['style_spec_version_id'] ?? null) : null,
        )->persist());

        return Prompt::findOrFail($promptId);
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<int, array{disk: string, path: string, filename: string, mime_type: string, size_bytes: int, caption: null}>
     */
    private function referenceImageEntries(array $paths): array
    {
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
}
