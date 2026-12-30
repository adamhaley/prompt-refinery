<?php

namespace App\Filament\Resources\Composites\Pages;

use App\Actions\PromoteCompositeAction;
use App\Filament\Resources\Composites\CompositeResource;
use App\Filament\Resources\Primitives\PrimitiveResource;
use App\Models\Composite;
use App\Models\Primitive;
use App\Models\PrimitiveType;
use App\Services\CompositeRunService;
use App\Services\LayoutSlotService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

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
        return [$this->rerenderAction(), $this->promoteAction()];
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

    private function promoteAction(): Action
    {
        return Action::make('promote')
            ->label('Promote')
            ->icon('heroicon-o-arrow-up-circle')
            ->color('info')
            ->modalHeading('Promote to primitive')
            ->schema([
                Select::make('primitive_type_id')
                    ->label('Primitive type')
                    ->options(
                        PrimitiveType::query()
                            ->orderBy('layer')
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (PrimitiveType $type): array => [
                                $type->id => "{$type->name} (layer {$type->layer})",
                            ])
                    )
                    ->required()
                    ->native(false),

                TextInput::make('name')->required(),

                TagsInput::make('tags'),
            ])
            ->action(function (array $data, Composite $record) {
                try {
                    $primitive = app(PromoteCompositeAction::class)(
                        $record,
                        PrimitiveType::findOrFail($data['primitive_type_id']),
                        $data['name'],
                        array_values($data['tags'] ?? []),
                        auth()->user(),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title('Composite could not be promoted')
                        ->body(implode("\n", Arr::flatten($exception->errors())))
                        ->danger()
                        ->send();

                    return null;
                }

                return redirect(PrimitiveResource::getUrl('view', ['record' => $primitive]));
            });
    }
}
