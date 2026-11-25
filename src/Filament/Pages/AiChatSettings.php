<?php

namespace Modules\AiChat\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\AiChat\Database\Seeders\DatabaseSeeder;
use Modules\AiChat\Settings\AiChatSettings as Settings;
use Saucebase\Core\Filament\Pages\SettingsPage;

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
     * Keys never travel to the browser: the form starts with them blank.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = parent::mutateFormDataBeforeFill($data);
        // One row per saved key, with the key itself left out.
        $data['api_keys'] = collect(array_keys(array_filter($data['api_keys'] ?? [])))
            ->map(fn (string $provider): array => ['provider' => $provider, 'key' => null])
            ->all();

        return $data;
    }

    /**
     * Rows back to a provider => key map: a blank key keeps the saved one, a
     * filled one replaces it, and a removed row deletes it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);
        $saved = app(Settings::class)->api_keys;
        $data['api_keys'] = collect($data['api_keys'] ?? [])
            ->mapWithKeys(fn (array $row): array => [$row['provider'] => filled($row['key'] ?? null) ? $row['key'] : ($saved[$row['provider']] ?? null)])
            ->filter()
            ->all();
        // A cleared textarea arrives as null; the setting is a string.
        $data['instructions'] ??= '';

        return $data;
    }

    /**
     * The providers laravel/ai is configured for, by config key.
     *
     * @return array<string, string>
     */
    protected function providerOptions(): array
    {
        return collect(array_keys(config('ai.providers', [])))
            ->mapWithKeys(fn (string $name): array => [$name => DatabaseSeeder::PROVIDERS[$name] ?? str($name)->headline()->toString()])
            ->all();
    }

    /**
     * Providers whose key comes from config/.env with none saved here, by label.
     *
     * @return list<string>
     */
    protected function environmentKeys(): array
    {
        $saved = array_filter(app(Settings::class)->api_keys);

        return collect($this->providerOptions())
            ->filter(fn (string $label, string $provider): bool => ! isset($saved[$provider]) && filled(config("ai.providers.{$provider}.key")))
            ->values()
            ->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Repeater::make('api_keys')
                ->label(__('API keys'))
                ->helperText(__('Saved encrypted and never shown again. Leave a key blank to keep it; remove the row to delete it. A key here wins over the one in .env.'))
                ->table([
                    TableColumn::make(__('Provider')),
                    TableColumn::make(__('Key')),
                ])
                ->schema([
                    Select::make('provider')
                        ->hiddenLabel()
                        ->options(fn (): array => $this->providerOptions())
                        ->required()
                        ->distinct(),
                    TextInput::make('key')
                        ->hiddenLabel()
                        ->password()
                        ->autocomplete('new-password')
                        // A provider with a saved key may stay blank; a new one needs its key.
                        ->required(fn (Get $get): bool => blank(app(Settings::class)->api_keys[$get('provider')] ?? null))
                        ->placeholder(fn (Get $get): string => filled(app(Settings::class)->api_keys[$get('provider')] ?? null) ? __('Saved: leave blank to keep') : __('Paste the key')),
                ])
                ->defaultItems(0)
                ->addActionLabel(__('Add a key')),
            Text::make(fn (): string => __('From your server environment: :providers. Add a key here to replace it.', ['providers' => implode(', ', $this->environmentKeys())]))
                ->color('neutral')
                ->hidden(fn (): bool => $this->environmentKeys() === []),
            Textarea::make('instructions')
                ->label(__('Instructions'))
                ->helperText(__('Added to the assistant\'s own instructions: what your product is, the tone to take, what to stay away from.'))
                ->rows(5),
            Repeater::make('models')
                ->label(__('Models users can pick'))
                ->helperText(__('Only models whose provider has a key are offered. Leave empty to use the provider\'s default model, with no picker.'))
                ->table([
                    TableColumn::make(__('Label')),
                    TableColumn::make(__('Provider')),
                    TableColumn::make(__('Model')),
                ])
                ->schema([
                    TextInput::make('label')->hiddenLabel()->required(),
                    Select::make('provider')->hiddenLabel()->options(fn (): array => $this->providerOptions())->required(),
                    TextInput::make('model')->hiddenLabel()->required()->placeholder('gpt-5.6-luna'),
                ])
                ->defaultItems(0)
                ->reorderable()
                ->addActionLabel(__('Add a model'))
                ->live(),
            Select::make('default_model')
                ->label(__('Default model'))
                ->options(fn (Get $get): array => collect($get('models') ?? [])->filter(fn ($row) => filled($row['model'] ?? null))->mapWithKeys(fn ($row) => [$row['model'] => $row['label'] ?: $row['model']])->all()),
            Section::make(__('Images'))
                ->description(__('Where generate_image sends its prompts. Blank: the AI_CHAT_IMAGE_* settings in .env, then laravel/ai\'s default.'))
                ->schema([
                    Select::make('image_provider')->label(__('Provider'))->options(fn (): array => $this->providerOptions()),
                    TextInput::make('image_model')->label(__('Model'))->placeholder('gpt-image-2'),
                    Select::make('image_quality')->label(__('Quality'))->options(['low' => __('Low'), 'medium' => __('Medium'), 'high' => __('High')]),
                ])
                ->columns(3),
        ]);
    }
}
