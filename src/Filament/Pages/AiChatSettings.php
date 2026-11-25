<?php

namespace Modules\AiChat\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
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
        $data['api_keys'] = [];

        return $data;
    }

    /**
     * A blank key field keeps the saved key; a filled one replaces it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = parent::mutateFormDataBeforeSave($data);
        $data['api_keys'] = [...app(Settings::class)->api_keys, ...array_filter($data['api_keys'] ?? [])];
        // A cleared textarea arrives as null; the setting is a string.
        $data['instructions'] ??= '';

        return $data;
    }

    /**
     * The providers that get a key field: the seeded ones, any a model row names, any with a saved key.
     *
     * @return list<string>
     */
    protected function keyedProviders(Get $get): array
    {
        return collect(array_keys(DatabaseSeeder::PROVIDERS))
            ->merge(collect($get('models') ?? [])->pluck('provider'))
            ->merge(array_keys(app(Settings::class)->api_keys))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('API keys'))
                ->description(__('Saved encrypted, and never shown again: leave a field blank to keep its key. A key here wins over the one in .env.'))
                ->schema(fn (Get $get): array => collect($this->keyedProviders($get))->map(fn (string $provider) => TextInput::make("api_keys.{$provider}")
                    ->label(DatabaseSeeder::PROVIDERS[$provider] ?? $provider)
                    ->password()
                    ->autocomplete('new-password')
                    ->placeholder(fn (): string => app(Settings::class)->hasKey($provider) ? __('A key is set') : __('No key'))
                )->all())
                ->columns(3),
            Textarea::make('instructions')
                ->label(__('Instructions'))
                ->helperText(__('Added to the assistant\'s own instructions: what your product is, the tone to take, what to stay away from.'))
                ->rows(5),
            Repeater::make('models')
                ->label(__('Models users can pick'))
                ->helperText(__('Leave empty to use the provider\'s default model, with no picker. Providers are configured in config/ai.php.'))
                ->schema([
                    TextInput::make('label')->label(__('Label'))->required(),
                    TextInput::make('provider')->label(__('Provider'))->placeholder('openai'),
                    TextInput::make('model')->label(__('Model'))->required()->placeholder('gpt-5.4-mini'),
                ])
                ->columns(3)
                ->defaultItems(0)
                ->live(),
            Select::make('default_model')
                ->label(__('Default model'))
                ->options(fn (Get $get): array => collect($get('models') ?? [])->filter(fn ($row) => filled($row['model'] ?? null))->mapWithKeys(fn ($row) => [$row['model'] => $row['label'] ?: $row['model']])->all()),
            Section::make(__('Images'))
                ->description(__('Where generate_image sends its prompts. Blank: the AI_CHAT_IMAGE_* settings in .env, then laravel/ai\'s default.'))
                ->schema([
                    Select::make('image_provider')->label(__('Provider'))->options(fn (): array => collect(array_keys(config('ai.providers', [])))->mapWithKeys(fn (string $name) => [$name => $name])->all()),
                    TextInput::make('image_model')->label(__('Model'))->placeholder('gpt-image-2'),
                    Select::make('image_quality')->label(__('Quality'))->options(['low' => __('Low'), 'medium' => __('Medium'), 'high' => __('High')]),
                ])
                ->columns(3),
        ]);
    }
}
