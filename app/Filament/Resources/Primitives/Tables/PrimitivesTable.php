<?php

namespace App\Filament\Resources\Primitives\Tables;

use App\Actions\RetirePrimitiveAction;
use App\Enums\PrimitiveStatus;
use App\Enums\PromptKind;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Models\Prompt;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PrimitivesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['primitiveType', 'adapter', 'artifact']))
            ->columns([
                ImageColumn::make('preview')
                    ->getStateUsing(fn (Primitive $record): ?string => str_starts_with((string) $record->artifact?->mime_type, 'image/')
                        ? route('artifacts.show', $record->artifact)
                        : null),

                TextColumn::make('name')
                    ->searchable(),

                TextColumn::make('primitiveType.name')
                    ->label('Type'),

                TextColumn::make('primitiveType.layer')
                    ->label('Layer'),

                TextColumn::make('tags')
                    ->badge(),

                TextColumn::make('adapter.name'),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (PrimitiveStatus|string|null $state): ?string => $state instanceof PrimitiveStatus ? $state->label() : $state)
                    ->color(fn (PrimitiveStatus|string|null $state): string => ($state instanceof PrimitiveStatus ? $state : PrimitiveStatus::tryFrom((string) $state)) === PrimitiveStatus::Active ? 'success' : 'gray'),

                TextColumn::make('created_at')
                    ->label('Promoted')
                    ->dateTime(),
            ])
            ->filters([
                SelectFilter::make('primitive_type_id')
                    ->label('Type')
                    ->options(fn (): array => PrimitiveType::query()->orderBy('name')->pluck('name', 'id')->all()),

                SelectFilter::make('layer')
                    ->options(fn (): array => PrimitiveType::query()->orderBy('layer')->pluck('layer', 'layer')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('primitiveType', fn (Builder $type): Builder => $type->where('layer', $data['value']))
                        : $query),

                Filter::make('tag')
                    ->schema([
                        TextInput::make('tag'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['tag'] ?? null)
                        ? $query->whereJsonContains('tags', $data['tag'])
                        : $query),

                SelectFilter::make('style_spec')
                    ->label('Style spec')
                    ->options(fn (): array => Prompt::query()->where('kind', PromptKind::StyleSpec)->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('styleSpecVersion', fn (Builder $version): Builder => $version->where('prompt_id', $data['value']))
                        : $query),

                SelectFilter::make('status')
                    ->options(collect(PrimitiveStatus::cases())->mapWithKeys(fn (PrimitiveStatus $status): array => [$status->value => $status->label()])->all())
                    ->default(PrimitiveStatus::Active->value),
            ])
            ->recordActions([
                Action::make('retire')
                    ->label('Retire')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->hidden(fn (Primitive $record): bool => $record->status === PrimitiveStatus::Retired)
                    ->action(fn (Primitive $record): Primitive => app(RetirePrimitiveAction::class)($record)),
            ]);
    }
}
