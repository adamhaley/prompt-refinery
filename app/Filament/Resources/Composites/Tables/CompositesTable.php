<?php

namespace App\Filament\Resources\Composites\Tables;

use App\Enums\CompositeStatus;
use App\Models\Composite;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompositesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['renderArtifact', 'layoutPromptVersion.prompt', 'testRun.adapter']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('render')
                    ->getStateUsing(fn (Composite $record): ?string => $record->renderArtifact !== null
                        ? route('artifacts.show', $record->renderArtifact)
                        : null),

                TextColumn::make('layoutPromptVersion.prompt.name')
                    ->label('Layout prompt'),

                TextColumn::make('branch_version')
                    ->label('Branch / version')
                    ->getStateUsing(fn (Composite $record): ?string => $record->layoutPromptVersion
                        ? $record->layoutPromptVersion->branch_name.' v'.$record->layoutPromptVersion->version_number
                        : null),

                TextColumn::make('testRun.adapter.name')
                    ->label('Adapter'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (CompositeStatus|string|null $state): ?string => $state instanceof CompositeStatus ? $state->label() : $state)
                    ->color(fn (CompositeStatus|string|null $state): string => ($state instanceof CompositeStatus ? $state : CompositeStatus::tryFrom((string) $state)) === CompositeStatus::Rendered ? 'success' : 'danger'),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ]);
    }
}
