<?php

namespace App\Filament\Resources\PrimitiveTypes\Schemas;

use App\Enums\BackgroundRule;
use App\Services\PrimitiveContractService;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PrimitiveTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->live(debounce: 400)
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state ?? ''))),

                TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                Textarea::make('description')
                    ->columnSpanFull(),

                TextInput::make('layer')
                    ->numeric()
                    ->minValue(1)
                    ->default(1)
                    ->required(),

                Select::make('background_rule')
                    ->options(collect(BackgroundRule::cases())->mapWithKeys(fn (BackgroundRule $rule) => [$rule->value => $rule->label()]))
                    ->default(BackgroundRule::Any->value)
                    ->required()
                    ->native(false),

                TagsInput::make('allowed_mime_types')
                    ->required()
                    ->columnSpanFull(),

                TextInput::make('aspect_ratio')
                    ->placeholder('1:1')
                    ->regex('/^\d+:\d+$/')
                    ->maxLength(255),

                TextInput::make('max_file_bytes')
                    ->numeric()
                    ->nullable(),

                TextInput::make('min_width')->numeric()->nullable(),
                TextInput::make('max_width')->numeric()->nullable(),
                TextInput::make('min_height')->numeric()->nullable(),
                TextInput::make('max_height')->numeric()->nullable(),

                CheckboxList::make('post_processing_steps')
                    ->options(PrimitiveContractService::POST_PROCESSING_STEPS)
                    ->columnSpanFull(),
            ]);
    }
}
