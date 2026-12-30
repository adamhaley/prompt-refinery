<?php

namespace App\Filament\Resources\Composites\Schemas;

use App\Enums\CompositeStatus;
use App\Filament\Resources\Composites\CompositeResource;
use App\Filament\Resources\Primitives\PrimitiveResource;
use App\Models\Composite;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class CompositeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Composite')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('layoutPromptVersion.prompt.name')->label('Layout prompt'),

                        TextEntry::make('layoutPromptVersion.branch_name')->label('Branch')->badge()->color('info'),

                        TextEntry::make('layoutPromptVersion.version_number')->label('Version')->prefix('v'),

                        TextEntry::make('testRun.adapter.name')->label('Adapter'),

                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(fn (CompositeStatus|string|null $state): ?string => $state instanceof CompositeStatus ? $state->label() : $state)
                            ->color(fn (CompositeStatus|string|null $state): string => ($state instanceof CompositeStatus ? $state : CompositeStatus::tryFrom((string) $state)) === CompositeStatus::Rendered ? 'success' : 'danger'),

                        TextEntry::make('created_at')->dateTime(),

                        TextEntry::make('size')
                            ->label('Size')
                            ->state(fn (Composite $record): string => $record->width.' × '.$record->height),

                        TextEntry::make('parent.id')
                            ->label('Parent composite')
                            ->placeholder('—')
                            ->formatStateUsing(fn ($state): string => '#'.$state)
                            ->url(fn (Composite $record): ?string => $record->parent
                                ? CompositeResource::getUrl('view', ['record' => $record->parent])
                                : null)
                            ->color('primary'),

                        TextEntry::make('error_message')
                            ->label('Error')
                            ->placeholder('—')
                            ->color('danger')
                            ->columnSpanFull(),
                    ]),

                Section::make('Render')
                    ->schema([
                        ViewEntry::make('renderArtifact')
                            ->hiddenLabel()
                            ->view('filament.composites.render')
                            ->columnSpanFull(),
                    ]),

                Section::make('Bindings')
                    ->schema([
                        TextEntry::make('bindings')
                            ->hiddenLabel()
                            ->state(function (Composite $record): array {
                                $lines = [];

                                foreach ($record->boundPrimitives() as $slot => $primitive) {
                                    $lines[] = new HtmlString(
                                        e($slot).' → <a class="text-primary-600 underline" href="'
                                        .e(PrimitiveResource::getUrl('view', ['record' => $primitive])).'">'
                                        .e($primitive->name).'</a>'
                                    );
                                }

                                return $lines;
                            })
                            ->listWithLineBreaks()
                            ->placeholder('No bindings'),
                    ]),

                Section::make('Values')
                    ->schema([
                        TextEntry::make('values')
                            ->hiddenLabel()
                            ->state(fn (Composite $record): array => collect($record->values ?? [])
                                ->map(fn ($value, $name): string => $name.': '.$value)
                                ->values()
                                ->all())
                            ->listWithLineBreaks()
                            ->placeholder('No values'),
                    ]),
            ]);
    }
}
