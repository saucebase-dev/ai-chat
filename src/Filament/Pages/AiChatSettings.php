<?php

namespace Modules\AiChat\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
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

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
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
        ]);
    }
}
