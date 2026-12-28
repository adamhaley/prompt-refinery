<?php

namespace App\Filament\Resources\Primitives;

use App\Filament\Resources\Primitives\Pages\ListPrimitives;
use App\Filament\Resources\Primitives\Pages\ViewPrimitive;
use App\Filament\Resources\Primitives\Schemas\PrimitiveInfolist;
use App\Filament\Resources\Primitives\Tables\PrimitivesTable;
use App\Models\Primitive;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PrimitiveResource extends Resource
{
    protected static ?string $model = Primitive::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Primitive Library';

    protected static ?int $navigationSort = 6;

    public static function infolist(Schema $schema): Schema
    {
        return PrimitiveInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PrimitivesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPrimitives::route('/'),
            'view' => ViewPrimitive::route('/{record}'),
        ];
    }
}
