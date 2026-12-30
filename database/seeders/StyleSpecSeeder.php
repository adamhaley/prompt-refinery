<?php

namespace Database\Seeders;

use App\EventSourcing\Aggregates\PromptAggregate;
use App\Models\Adapter;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\Prompt;
use App\Models\User;
use App\Services\CompositeRunService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StyleSpecSeeder extends Seeder
{
    private const REFERENCE_IMAGE_PATH = 'reference-images/refinery-house-style.svg';

    public function run(): void
    {
        config(['queue.default' => 'sync']);

        $user = User::query()->where('email', 'test@example.com')->first()
            ?? User::query()->orderBy('id')->first();

        if (! $user) {
            return;
        }

        $styleSpec = $this->seedStyleSpec($user);
        $this->seedIconGenerator($user, $styleSpec);
        $adapter = $this->seedMockCoder();
        $layout = $this->seedLayout($user, $styleSpec);
        $this->seedPrimitiveType();
        $this->seedComposite($user, $adapter, $layout);
    }

    private function seedStyleSpec(User $user): Prompt
    {
        $existing = Prompt::query()->where('slug', 'refinery-house-style')->first();

        if ($existing) {
            return $existing;
        }

        $svg = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" rx="12" fill="#0f766e"/>'
            .'<path d="M24 20 12 32l12 12M40 20l12 12-12 12" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
            .'</svg>';

        $disk = Storage::disk(config('filesystems.artifacts_disk', 'artifacts'));
        $disk->put(self::REFERENCE_IMAGE_PATH, $svg);

        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(
            name: 'Refinery House Style',
            slug: 'refinery-house-style',
            summary: 'Visual style shared by every generated Prompt Refinery asset.',
            categories: ['image'],
            createdBy: $user->id,
            title: 'Refinery House Style v1',
            systemPrompt: 'Use flat geometric shapes with 2px rounded strokes. Palette: #0f766e teal, #f8fafc off-white, #0f172a ink. No gradients or drop shadows. Leave generous whitespace around every element.',
            notes: 'Initial version.',
            kind: 'style_spec',
            referenceImages: [[
                'disk' => config('filesystems.artifacts_disk', 'artifacts'),
                'path' => self::REFERENCE_IMAGE_PATH,
                'filename' => basename(self::REFERENCE_IMAGE_PATH),
                'mime_type' => 'image/svg+xml',
                'size_bytes' => strlen($svg),
                'caption' => 'Teal rounded square with a white code-bracket glyph.',
            ]],
        )->persist());

        return Prompt::query()->findOrFail($id);
    }

    private function seedIconGenerator(User $user, Prompt $styleSpec): void
    {
        if (Prompt::query()->where('slug', 'svg-icon-generator')->exists()) {
            return;
        }

        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(
            name: 'SVG Icon Generator',
            slug: 'svg-icon-generator',
            summary: 'Generates a square SVG icon in the house style.',
            categories: ['image'],
            createdBy: $user->id,
            title: 'SVG Icon Generator v1',
            systemPrompt: 'You design small, square SVG icons.',
            userPromptTemplate: 'Draw an SVG icon of {{subject}}.',
            notes: 'Initial version.',
            styleSpecVersionId: $styleSpec->current_version_id,
        )->persist());
    }

    private function seedMockCoder(): Adapter
    {
        return Adapter::updateOrCreate(
            ['slug' => 'mock-layout-coder'],
            [
                'name' => 'Mock Layout Coder',
                'category' => 'coding',
                'provider' => 'Mock',
                'config' => ['model' => 'mock-coder-1'],
                'is_active' => true,
                'supports_streaming' => false,
                'supports_system_prompt' => false,
                'supports_images' => false,
                'supports_video' => false,
                'supports_code' => true,
            ]
        );
    }

    private function seedLayout(User $user, Prompt $styleSpec): Prompt
    {
        $existing = Prompt::query()->where('slug', 'og-card-layout')->first();

        if ($existing) {
            return $existing;
        }

        $id = (string) Str::uuid();

        Model::unguarded(fn () => PromptAggregate::retrieve($id)->create(
            name: 'OG Card Layout',
            slug: 'og-card-layout',
            summary: 'Lays out a 1200x630 Open Graph card with a headline and an icon.',
            categories: ['coding'],
            createdBy: $user->id,
            title: 'OG Card Layout v1',
            userPromptTemplate: 'Write a single self-contained HTML document for a 1200x630 Open Graph card. Show the headline {{headline}} in large type and place the icon {{icon:svg-icon}} on the left.',
            notes: 'Initial version.',
            styleSpecVersionId: $styleSpec->current_version_id,
        )->persist());

        return Prompt::query()->findOrFail($id);
    }

    private function seedPrimitiveType(): void
    {
        PrimitiveType::updateOrCreate(
            ['slug' => 'og-card'],
            [
                'name' => 'OG Card',
                'layer' => 2,
                'allowed_mime_types' => ['image/png'],
                'post_processing_steps' => [],
            ]
        );
    }

    private function seedComposite(User $user, Adapter $adapter, Prompt $layout): void
    {
        $version = $layout->currentVersion;
        $icon = Primitive::query()
            ->whereHas('primitiveType', fn ($query) => $query->where('slug', 'svg-icon'))
            ->orderBy('id')
            ->first();

        if (! $version || ! $icon) {
            return;
        }

        if (Composite::query()->where('layout_prompt_version_id', $version->id)->exists()) {
            return;
        }

        try {
            app(CompositeRunService::class)->run(
                $adapter,
                $version,
                ['icon' => $icon],
                ['headline' => 'Prompt Refinery'],
                $user->id,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
