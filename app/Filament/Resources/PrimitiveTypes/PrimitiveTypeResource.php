<?php

namespace App\Filament\Resources\PrimitiveTypes;

use App\Filament\Resources\PrimitiveTypes\Pages\CreatePrimitiveType;
use App\Filament\Resources\PrimitiveTypes\Pages\EditPrimitiveType;
use App\Filament\Resources\PrimitiveTypes\Pages\ListPrimitiveTypes;
use App\Filament\Resources\PrimitiveTypes\Schemas\PrimitiveTypeForm;
use App\Filament\Resources\PrimitiveTypes\Tables\PrimitiveTypesTable;
use App\Models\PrimitiveType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PrimitiveTypeResource extends Resource
{
    protected static ?string $model = PrimitiveType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'Primitive Types';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return PrimitiveTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PrimitiveTypesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPrimitiveTypes::route('/'),
            'create' => CreatePrimitiveType::route('/create'),
            'edit' => EditPrimitiveType::route('/{record}/edit'),
        ];
    }
}
