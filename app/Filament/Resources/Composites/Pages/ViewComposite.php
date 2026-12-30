<?php

namespace App\Filament\Resources\Composites\Pages;

use App\Filament\Resources\Composites\CompositeResource;
use App\Models\Composite;
use App\Models\Primitive;
use App\Services\CompositeRunService;
use App\Services\LayoutSlotService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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

    protected function getHeaderActions(): array
    {
        return [$this->rerenderAction()];
    }

    private function rerenderAction(): Action
    {
        return Action::make('rerender')
            ->label('Re-render')
            ->icon('heroicon-o-arrow-path')
            ->modalHeading('Re-render with different primitives')
            ->fillForm(fn (Composite $record): array => [
                'bindings' => $record->bindings ?? [],
                'values' => $record->values ?? [],
            ])
            ->schema(function (Composite $record): array {
                $template = (string) $record->layoutPromptVersion?->user_prompt_template;
                $layoutSlots = app(LayoutSlotService::class);

                $fields = [];

                foreach ($layoutSlots->slots($template) as $slot) {
                    $fields[] = Select::make('bindings.'.$slot['name'])
                        ->label($slot['name'])
                        ->required()
                        ->searchable()
                        ->options(fn (): array => Primitive::query()
                            ->active()
                            ->whereHas('primitiveType', fn ($query) => $query->where('slug', $slot['primitive_type_slug']))
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all());
                }

                foreach ($layoutSlots->valueNames($template) as $name) {
                    $fields[] = TextInput::make('values.'.$name)->label($name);
                }

                return $fields;
            })
            ->action(function (array $data, Composite $record) {
                $bindings = array_map(intval(...), array_filter($data['bindings'] ?? [], fn (mixed $id): bool => filled($id)));
                $values = array_map(strval(...), array_filter($data['values'] ?? [], fn (mixed $value): bool => $value !== null));

                $composite = app(CompositeRunService::class)->rerender($record, $bindings, $values, (int) auth()->id());

                return redirect(CompositeResource::getUrl('view', ['record' => $composite]));
            });
    }
}
