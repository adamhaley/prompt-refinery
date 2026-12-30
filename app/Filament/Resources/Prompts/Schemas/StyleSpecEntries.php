<?php

namespace App\Filament\Resources\Prompts\Schemas;

use App\Enums\PromptKind;
use App\Models\PromptReferenceImage;
use App\Models\PromptVersion;
use Closure;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;

class StyleSpecEntries
{
    /**
     * @param  Closure(mixed): ?PromptVersion  $resolveVersion  Turns the entry's record into the version to describe.
     * @return array<int, ImageEntry|TextEntry>
     */
    public static function make(Closure $resolveVersion): array
    {
        return [
            ImageEntry::make('style_spec_reference_images')
                ->label('Reference Images')
                ->height(120)
                ->state(fn ($record): array => self::referenceImageUrls($resolveVersion($record)))
                ->visible(fn ($record): bool => self::kindOf($resolveVersion($record)) === PromptKind::StyleSpec)
                ->columnSpanFull(),

            TextEntry::make('linked_style_spec')
                ->label('Style Spec')
                ->state(fn ($record): ?string => self::styleSpecLabel($resolveVersion($record)))
                ->placeholder('None')
                ->visible(fn ($record): bool => self::kindOf($resolveVersion($record)) === PromptKind::Generation),
        ];
    }

    public static function versionLabel(PromptVersion $version): string
    {
        return "{$version->prompt?->name} — {$version->branch_name} v{$version->version_number}";
    }

    /**
     * @return array<int, string>
     */
    private static function referenceImageUrls(?PromptVersion $version): array
    {
        return $version?->referenceImages
            ->map(fn (PromptReferenceImage $image): string => route('reference-images.show', $image))
            ->all() ?? [];
    }

    private static function styleSpecLabel(?PromptVersion $version): ?string
    {
        $styleSpec = $version?->styleSpecVersion;

        return $styleSpec ? self::versionLabel($styleSpec->loadMissing('prompt')) : null;
    }

    private static function kindOf(?PromptVersion $version): ?PromptKind
    {
        return $version?->prompt?->kind;
    }
}
