<?php

namespace App\Filament\Resources\Composites\Pages;

use App\Filament\Resources\Composites\CompositeResource;
use Filament\Resources\Pages\ListRecords;

class ListComposites extends ListRecords
{
    protected static string $resource = CompositeResource::class;
}
