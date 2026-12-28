<?php

namespace App\Filament\Resources\PrimitiveTypes\Tables;

use App\Enums\BackgroundRule;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PrimitiveTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('layer')
                    ->sortable(),

                TextColumn::make('allowed_mime_types')
                    ->label('Allowed MIME types')
                    ->badge(),

                TextColumn::make('background_rule')
                    ->formatStateUsing(fn (BackgroundRule|string|null $state): ?string => $state instanceof BackgroundRule ? $state->label() : $state)
                    ->badge(),

                TextColumn::make('primitives_count')
                    ->label('Primitives')
                    ->counts('primitives')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
