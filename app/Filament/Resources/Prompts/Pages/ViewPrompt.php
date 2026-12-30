<?php

namespace App\Filament\Resources\Prompts\Pages;

use App\Enums\AdapterCategory;
use App\Enums\PrimitiveStatus;
use App\Enums\PromptStatus;
use App\EventSourcing\Aggregates\PromptAggregate;
use App\Filament\Resources\Composites\CompositeResource;
use App\Filament\Resources\Prompts\PromptResource;
use App\Filament\Resources\Prompts\Schemas\StyleSpecEntries;
use App\Models\Adapter;
use App\Models\Primitive;
use App\Models\Prompt;
use App\Models\PromptVersion;
use App\Services\CompositeRunService;
use App\Services\LayoutSlotService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class ViewPrompt extends ViewRecord
{
    protected static string $resource = PromptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new_version')
                ->label('New Version')
                ->icon('heroicon-o-plus')
                ->url(fn () => PromptResource::getUrl('edit', ['record' => $this->record])),

            $this->composeAction(),

            Action::make('archive')
                ->label('Archive')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn () => $this->record->status !== PromptStatus::Archived)
                ->action(function () {
                    /** @var Prompt $prompt */
                    $prompt = $this->record;
                    PromptAggregate::retrieve($prompt->id)
                        ->archive(auth()->id())
                        ->persist();
                    $this->refreshFormData(['status']);
                }),

            Action::make('reactivate')
                ->label('Reactivate')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn () => $this->record->status === PromptStatus::Archived)
                ->action(function () {
                    /** @var Prompt $prompt */
                    $prompt = $this->record;
                    PromptAggregate::retrieve($prompt->id)
                        ->reactivate(auth()->id())
                        ->persist();
                    $this->refreshFormData(['status']);
                }),

            DeleteAction::make(),
        ];
    }

    protected function composeAction(): Action
    {
        return Action::make('compose')
            ->label('Compose')
            ->icon('heroicon-o-photo')
            ->visible(fn (): bool => $this->composeSlots() !== [])
            ->schema(fn (): array => $this->composeFormComponents())
            ->action(function (array $data): void {
                $version = $this->composeVersion();

                if ($version === null) {
                    return;
                }

                try {
                    $composite = app(CompositeRunService::class)->run(
                        Adapter::query()->findOrFail($data['adapter_id']),
                        $version,
                        array_map('intval', $data['bindings'] ?? []),
                        array_map('strval', $data['values'] ?? []),
                        (int) auth()->id(),
                        (int) $data['width'],
                        (int) $data['height'],
                    );
                } catch (ValidationException $e) {
                    $prefix = 'mountedActions.0.data.';

                    throw ValidationException::withMessages(
                        collect($e->errors())
                            ->flatten()
                            ->mapWithKeys(function (string $message) use ($prefix): array {
                                $slot = preg_match('/^Slot (\w+) /', $message, $match) ? $match[1] : null;

                                return [$prefix.($slot !== null ? 'bindings.'.$slot : 'adapter_id') => $message];
                            })
                            ->all()
                    );
                }

                $this->redirect(CompositeResource::getUrl('view', ['record' => $composite]));
            });
    }

    protected function composeVersion(): ?PromptVersion
    {
        /** @var Prompt $prompt */
        $prompt = $this->record;

        return $prompt->currentVersion;
    }

    /**
     * @return list<array{name: string, primitive_type_slug: string}>
     */
    protected function composeSlots(): array
    {
        $template = $this->composeVersion()?->user_prompt_template;

        return $template === null ? [] : app(LayoutSlotService::class)->slots($template);
    }

    /**
     * @return list<Select|TextInput>
     */
    protected function composeFormComponents(): array
    {
        $template = (string) $this->composeVersion()?->user_prompt_template;

        $components = [
            Select::make('adapter_id')
                ->label('Adapter')
                ->required()
                ->options(fn (): array => Adapter::query()
                    ->where('is_active', true)
                    ->whereIn('category', [AdapterCategory::Coding, AdapterCategory::Chat])
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all()),
        ];

        foreach ($this->composeSlots() as $slot) {
            $components[] = Select::make('bindings.'.$slot['name'])
                ->label($slot['name'].' ('.$slot['primitive_type_slug'].')')
                ->required()
                ->searchable()
                ->options(fn (): array => Primitive::query()
                    ->where('status', PrimitiveStatus::Active)
                    ->whereHas('primitiveType', fn ($type) => $type->where('slug', $slot['primitive_type_slug']))
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all());
        }

        foreach (app(LayoutSlotService::class)->valueNames($template) as $name) {
            $components[] = TextInput::make('values.'.$name)
                ->label($name)
                ->required();
        }

        $components[] = TextInput::make('width')->numeric()->required()->minValue(1)->default(1200);
        $components[] = TextInput::make('height')->numeric()->required()->minValue(1)->default(630);

        return $components;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Prompt Details')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (PromptStatus $state): string => match ($state) {
                                PromptStatus::Draft => 'gray',
                                PromptStatus::Active => 'success',
                                PromptStatus::Archived => 'danger',
                            }),
                        TextEntry::make('updater.name')->label('Last Edited By'),
                        TextEntry::make('summary')->columnSpanFull(),
                    ]),

                Section::make('Branches')
                    ->columns(1)
                    ->schema([
                        RepeatableEntry::make('branches')
                            ->label('')
                            ->schema([
                                TextEntry::make('name')->label('Branch')->badge()->color('info'),
                                TextEntry::make('baseVersion.version_number')
                                    ->label('Based On')
                                    ->prefix('v'),
                                TextEntry::make('creator.name')->label('Created By'),
                                TextEntry::make('created_at')->label('Created')->since(),
                            ])
                            ->columns(4),
                    ]),

                Section::make('Current Version')
                    ->schema([
                        TextEntry::make('currentVersion.branch_name')
                            ->label('Branch')
                            ->badge()
                            ->color('info'),
                        TextEntry::make('currentVersion.version_number')
                            ->label('Version')
                            ->prefix('v'),
                        TextEntry::make('currentVersion.title')
                            ->label('Title'),
                        TextEntry::make('currentVersion.notes')
                            ->label('Notes'),
                        TextEntry::make('currentVersion.system_prompt')
                            ->label('System Prompt')
                            ->prose()
                            ->columnSpanFull(),
                        TextEntry::make('currentVersion.user_prompt_template')
                            ->label('User Prompt Template')
                            ->prose()
                            ->columnSpanFull(),
                        TextEntry::make('currentVersion.developer_prompt')
                            ->label('Developer Prompt')
                            ->prose()
                            ->columnSpanFull(),
                        ...StyleSpecEntries::make(fn (Prompt $record): ?PromptVersion => $record->currentVersion),
                    ]),
            ]);
    }
}
