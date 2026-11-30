<?php

namespace Modules\AiChat\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\AiChat\Ai\Demo\Demos;
use Modules\AiChat\Ai\Providers;
use Modules\AiChat\Settings\AiChatSettings as Settings;
use Saucebase\Core\Filament\Pages\SettingsPage;

/**
 * The form shows one group per provider (its key and its models); the
 * settings keep a flat model list and a provider => key map. The fill and
 * save hooks convert between the two.
 */
class AiChatSettings extends SettingsPage
{
    protected static ?int $navigationSort = 95;

    protected static string $settings = Settings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage ai chat') ?? false;
    }

    public static function getNavigationLabel(): string
    {
        return __('AI chat');
    }

    public function getTitle(): string
    {
        return __('AI chat');
    }

    /**
     * Settings to groups: providers in the order their models appear, then any
     * with only a saved key. Keys never travel to the browser.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = parent::mutateFormDataBeforeFill($data);
        $models = collect($data['models'] ?? []);

        $data['providers'] = $models->pluck('provider')
            ->merge(array_keys(array_filter($data['api_keys'] ?? [])))
            ->filter()
            ->unique()
            ->map(fn (string $provider): array => [
                'provider' => $provider,
                'key' => null,
                'forget_key' => false,
                'models' => $models->where('provider', $provider)
                    ->map(fn (array $row): array => ['label' => $row['label'], 'model' => $row['model']])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        unset($data['models'], $data['api_keys']);

        return $data;
    }

    /**
     * Groups back to settings. A blank key keeps the saved one, a filled one
     * replaces it, "Remove saved key" or a removed group deletes it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);
        $saved = app(Settings::class)->api_keys;
        $groups = collect($data['providers'] ?? []);

        $data['api_keys'] = $groups
            ->mapWithKeys(fn (array $group): array => [$group['provider'] => match (true) {
                filled($group['key'] ?? null) => $group['key'],
                (bool) ($group['forget_key'] ?? false) => null,
                default => $saved[$group['provider']] ?? null,
            }])
            ->filter()
            ->all();

        $data['models'] = $groups
            ->flatMap(fn (array $group): array => collect($group['models'] ?? [])
                ->map(fn (array $row): array => ['label' => $row['label'], 'provider' => $group['provider'], 'model' => $row['model']])
                ->all())
            ->values()
            ->all();

        unset($data['providers']);

        // A cleared textarea arrives as null; the setting is a string.
        $data['instructions'] ??= '';

        return $data;
    }

    protected function keyPlaceholder(?string $provider): string
    {
        return match (true) {
            filled(app(Settings::class)->api_keys[$provider] ?? null) => __('Saved: leave blank to keep'),
            filled(config("ai.providers.{$provider}.key")) => __('From your server environment: leave blank to use it'),
            default => __('Paste the key'),
        };
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Models'))
                ->description(__('The AI providers the chat calls, and the models people pick from. A model is offered once its provider has a key.'))
                ->icon(Heroicon::OutlinedCpuChip)
                ->schema([
                    Callout::make(__('Test mode is on'))
                        ->description(__('The chat offers the demo models instead of these, and calls no provider. Turn AI_CHAT_TEST_MODE off in .env to use them.'))
                        ->info()
                        ->visible(fn (): bool => Demos::enabled()),
                    Repeater::make('providers')
                        ->hiddenLabel()
                        ->helperText(__('Keys are stored encrypted and never shown again. A key saved here replaces the one in the server\'s .env.'))
                        ->schema([
                            Grid::make(2)->schema([
                                Select::make('provider')
                                    ->label(__('Provider'))
                                    ->options(fn (): array => Providers::text())
                                    ->required()
                                    ->distinct()
                                    ->live(),
                                TextInput::make('key')
                                    ->label(__('API key'))
                                    ->password()
                                    ->autocomplete('new-password')
                                    ->placeholder(fn (Get $get): string => $this->keyPlaceholder($get('provider'))),
                            ]),
                            Checkbox::make('forget_key')
                                ->label(__('Remove saved key'))
                                ->visible(fn (Get $get): bool => filled(app(Settings::class)->api_keys[$get('provider')] ?? null)),
                            Repeater::make('models')
                                ->label(__('Models'))
                                ->table([
                                    TableColumn::make(__('Name in the chat')),
                                    TableColumn::make(__('Model ID')),
                                ])
                                ->schema([
                                    TextInput::make('label')->hiddenLabel()->required()->placeholder('GPT-5.6 Luna'),
                                    TextInput::make('model')->hiddenLabel()->required()->placeholder('gpt-5.6-luna'),
                                ])
                                ->defaultItems(0)
                                ->reorderable()
                                ->addActionLabel(__('Add a model')),
                        ])
                        ->itemLabel(fn (array $state): ?string => filled($state['provider'] ?? null) ? Providers::label($state['provider']) : null)
                        ->collapsible()
                        ->defaultItems(0)
                        ->addActionLabel(__('Add a provider'))
                        ->live(),
                    Select::make('default_model')
                        ->label(__('Default model'))
                        ->helperText(__('Selected when a chat starts. If its provider has no key, the first offered model is used.'))
                        ->placeholder(fn (Get $get): string => $this->modelOptions($get) === [] ? __('Add a model above first') : __('The first offered model'))
                        // Grouped by provider, as the picker above.
                        ->options(fn (Get $get): array => $this->modelOptions($get)),
                ]),

            Section::make(__('Assistant'))
                ->description(__('What the assistant should know about your product, and how it should answer.'))
                ->icon(Heroicon::OutlinedSparkles)
                ->schema([
                    Textarea::make('instructions')
                        ->label(__('Instructions'))
                        ->helperText(__('Added to the assistant\'s built-in instructions.'))
                        ->placeholder(__('Example: You help customers of Acme, a project management tool. Answer briefly and in a friendly tone. Never discuss pricing; point people to the sales team.'))
                        ->rows(5),
                ]),

            Section::make(__('Images'))
                ->description(__('Which model draws the pictures the assistant creates. Leave blank to use the defaults from the server\'s .env.'))
                ->icon(Heroicon::OutlinedPhoto)
                ->schema([
                    Select::make('image_provider')->label(__('Provider'))->options(fn (): array => Providers::images()),
                    TextInput::make('image_model')->label(__('Model ID'))->placeholder('gpt-image-2'),
                    Select::make('image_quality')->label(__('Quality'))->options(['low' => __('Low'), 'medium' => __('Medium'), 'high' => __('High')]),
                ])
                ->columns(3),

            Section::make(__('WebMCP (beta)'))
                ->description(__('Lets a visitor\'s own AI agent in their browser use the chat: ask it, read and switch chats. Only in browsers that support WebMCP, a draft standard.'))
                ->icon(Heroicon::OutlinedBeaker)
                ->schema([
                    Toggle::make('webmcp_enabled')->label(__('Offer the chat to browser agents')),
                ]),
        ]);
    }

    /**
     * The default model's choices: each provider's models, grouped by provider.
     *
     * @return array<string, array<string, string>>
     */
    protected function modelOptions(Get $get): array
    {
        return collect($get('providers') ?? [])
            ->filter(fn ($group) => filled($group['provider'] ?? null))
            ->mapWithKeys(fn ($group) => [Providers::label($group['provider']) => collect($group['models'] ?? [])
                ->filter(fn ($row) => filled($row['model'] ?? null))
                ->mapWithKeys(fn ($row) => [$row['model'] => $row['label'] ?: $row['model']])
                ->all()])
            ->filter()
            ->all();
    }
}
