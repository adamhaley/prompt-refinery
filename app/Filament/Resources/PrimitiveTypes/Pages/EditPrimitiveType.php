<?php

namespace App\Filament\Resources\PrimitiveTypes\Pages;

use App\Filament\Resources\PrimitiveTypes\PrimitiveTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPrimitiveType extends EditRecord
{
    protected static string $resource = PrimitiveTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
