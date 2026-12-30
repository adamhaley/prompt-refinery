<?php

namespace App\Filament\Resources\Primitives\Schemas;

use App\Enums\PrimitiveStatus;
use App\Filament\Resources\Composites\CompositeResource;
use App\Filament\Resources\TestRuns\TestRunResource;
use App\Models\Primitive;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PrimitiveInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Primitive')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name'),

                        TextEntry::make('primitiveType.name')->label('Type'),

                        TextEntry::make('primitiveType.layer')->label('Layer'),

                        TextEntry::make('tags')->badge()->placeholder('None'),

                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(fn (PrimitiveStatus|string|null $state): ?string => $state instanceof PrimitiveStatus ? $state->label() : $state)
                            ->color(fn (PrimitiveStatus|string|null $state): string => ($state instanceof PrimitiveStatus ? $state : PrimitiveStatus::tryFrom((string) $state)) === PrimitiveStatus::Active ? 'success' : 'gray'),

                        TextEntry::make('retired_at')->dateTime()->placeholder('—'),

                        TextEntry::make('promoter.name')->label('Promoted by'),

                        TextEntry::make('created_at')->label('Promoted')->dateTime(),
                    ]),

                Section::make('Preview')
                    ->schema([
                        ViewEntry::make('artifact')
                            ->hiddenLabel()
                            ->view('filament.primitives.preview')
                            ->columnSpanFull(),
                    ]),

                Section::make('Provenance')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('promptVersion.prompt.name')->label('Prompt'),

                        TextEntry::make('promptVersion.branch_name')->label('Branch'),

                        TextEntry::make('promptVersion.version_number')
                            ->label('Version')
                            ->prefix('v'),

                        TextEntry::make('styleSpecVersion.id')
                            ->label('Style spec')
                            ->state(fn (Primitive $record): ?string => $record->styleSpecVersion
                                ? sprintf('%s (%s v%s)', $record->styleSpecVersion->prompt?->name, $record->styleSpecVersion->branch_name, $record->styleSpecVersion->version_number)
                                : null)
                            ->placeholder('—'),

                        TextEntry::make('adapter.name')->label('Adapter'),

                        TextEntry::make('testRun.model')->label('Model')->placeholder('—'),

                        TextEntry::make('testRun.id')
                            ->label('Test run')
                            ->formatStateUsing(fn ($state): string => '#'.$state)
                            ->url(fn (Primitive $record): string => TestRunResource::getUrl('view', ['record' => $record->testRun]))
                            ->color('primary'),

                        TextEntry::make('composite_id')
                            ->label('Composite')
                            ->formatStateUsing(fn ($state): string => '#'.$state)
                            ->url(fn (Primitive $record): string => CompositeResource::getUrl('view', ['record' => $record->composite_id]))
                            ->color('primary')
                            ->visible(fn (Primitive $record): bool => $record->composite_id !== null),

                        TextEntry::make('sourceArtifact.filename')->label('Source artifact'),

                        TextEntry::make('post_processing_applied')
                            ->label('Post-processing')
                            ->badge()
                            ->placeholder('None'),
                    ]),
            ]);
    }
}
