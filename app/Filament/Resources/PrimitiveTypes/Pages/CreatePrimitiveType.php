<?php

namespace App\Filament\Resources\PrimitiveTypes\Pages;

use App\Filament\Resources\PrimitiveTypes\PrimitiveTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePrimitiveType extends CreateRecord
{
    protected static string $resource = PrimitiveTypeResource::class;

    protected static bool $canCreateAnother = false;
}
