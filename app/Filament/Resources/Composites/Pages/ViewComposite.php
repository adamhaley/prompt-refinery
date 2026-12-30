<?php

namespace App\Filament\Resources\Composites\Pages;

use App\Filament\Resources\Composites\CompositeResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewComposite extends ViewRecord
{
    protected static string $resource = CompositeResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->loadMissing([
            'testRun.adapter',
            'layoutPromptVersion.prompt',
            'layoutArtifact',
            'renderArtifact',
            'parent',
        ]);
    }
}
