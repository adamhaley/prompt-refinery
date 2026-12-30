<?php

namespace App\Filament\Resources\Composites;

use App\Filament\Resources\Composites\Pages\ListComposites;
use App\Filament\Resources\Composites\Pages\ViewComposite;
use App\Filament\Resources\Composites\Schemas\CompositeInfolist;
use App\Filament\Resources\Composites\Tables\CompositesTable;
use App\Models\Composite;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CompositeResource extends Resource
{
    protected static ?string $model = Composite::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $navigationLabel = 'Composites';

    protected static ?int $navigationSort = 7;

    public static function infolist(Schema $schema): Schema
    {
        return CompositeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompositesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListComposites::route('/'),
            'view' => ViewComposite::route('/{record}'),
        ];
    }
}
