<?php

namespace App\Filament\Resources\PrimitiveTypes\Pages;

use App\Filament\Resources\PrimitiveTypes\PrimitiveTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPrimitiveTypes extends ListRecords
{
    protected static string $resource = PrimitiveTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
