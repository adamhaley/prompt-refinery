<?php

namespace App\Filament\Resources\TestRuns\RelationManagers;

use App\Actions\PromoteArtifactAction;
use App\Actions\ReviewArtifactAction;
use App\Enums\ArtifactReviewStatus;
use App\Models\Artifact;
use App\Models\PrimitiveType;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class ArtifactsRelationManager extends RelationManager
{
    protected static string $relationship = 'artifacts';

    protected static ?string $title = 'Artifacts for review';

    /**
     * Hide the review table when the run produced nothing to review.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->artifacts()->exists() && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('filename')
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('reviewer'))
            ->columns([
                TextColumn::make('filename'),

                TextColumn::make('mime_type')
                    ->label('MIME type'),

                TextColumn::make('review_status')
                    ->label('Review status')
                    ->badge()
                    ->formatStateUsing(fn (ArtifactReviewStatus $state): string => $state->label())
                    ->color(fn (ArtifactReviewStatus $state): string => $state->color()),

                TextColumn::make('reviewer.name')
                    ->label('Reviewer')
                    ->placeholder('—'),

                TextColumn::make('created_at')
                    ->label('Created')
                    ->since()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->hidden(fn (Artifact $record): bool => $record->review_status === ArtifactReviewStatus::Approved)
                    ->action(function (Artifact $record): void {
                        app(ReviewArtifactAction::class)($record, ArtifactReviewStatus::Approved, auth()->user());

                        Notification::make()->title('Artifact approved')->success()->send();
                    }),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->hidden(fn (Artifact $record): bool => $record->review_status === ArtifactReviewStatus::Rejected)
                    ->action(function (Artifact $record): void {
                        app(ReviewArtifactAction::class)($record, ArtifactReviewStatus::Rejected, auth()->user());

                        Notification::make()->title('Artifact rejected')->success()->send();
                    }),

                Action::make('promote')
                    ->label('Promote')
                    ->icon('heroicon-o-arrow-up-circle')
                    ->color('info')
                    ->modalHeading('Promote to primitive')
                    ->hidden(fn (Artifact $record): bool => $record->review_status === ArtifactReviewStatus::Rejected)
                    ->schema(fn (Artifact $record): array => [
                        Select::make('primitive_type_id')
                            ->label('Primitive type')
                            ->options(
                                PrimitiveType::query()
                                    ->orderBy('layer')
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (PrimitiveType $type): array => [
                                        $type->id => "{$type->name} (layer {$type->layer})",
                                    ])
                            )
                            ->required()
                            ->native(false),

                        TextInput::make('name')
                            ->default(pathinfo($record->filename, PATHINFO_FILENAME))
                            ->required(),

                        TagsInput::make('tags'),
                    ])
                    ->action(function (Artifact $record, array $data): void {
                        try {
                            app(PromoteArtifactAction::class)(
                                $record,
                                PrimitiveType::findOrFail($data['primitive_type_id']),
                                $data['name'],
                                array_values($data['tags'] ?? []),
                                auth()->user(),
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title('Artifact could not be promoted')
                                ->body(implode("\n", Arr::flatten($exception->errors())))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Artifact promoted to primitive')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
