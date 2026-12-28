<?php

namespace App\Filament\Resources\Primitives\Pages;

use App\Actions\RetirePrimitiveAction;
use App\Enums\PrimitiveStatus;
use App\Filament\Resources\Primitives\PrimitiveResource;
use App\Models\Primitive;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewPrimitive extends ViewRecord
{
    protected static string $resource = PrimitiveResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->loadMissing([
            'primitiveType',
            'promoter',
            'artifact',
            'sourceArtifact',
            'adapter',
            'testRun',
            'promptVersion.prompt',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retire')
                ->label('Retire')
                ->color('danger')
                ->requiresConfirmation()
                ->hidden(fn (Primitive $record): bool => $record->status === PrimitiveStatus::Retired)
                ->action(function (Primitive $record): void {
                    app(RetirePrimitiveAction::class)($record);
                    $this->record = $record->fresh();
                }),
        ];
    }
}
