<?php

namespace Modules\AiChat\Filament\Resources\Conversations;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Filament\Resources\Conversations\Pages\ListConversations;
use Modules\AiChat\Filament\Resources\Conversations\Pages\ViewConversation;

/**
 * Every user's chats, read-only: support reads what the assistant said.
 */
class ConversationResource extends Resource
{
    protected static ?string $model = Conversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 120;

    public static function getNavigationLabel(): string
    {
        return __('Chats');
    }

    public static function getModelLabel(): string
    {
        return __('Chat');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage ai chat') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('participant')->withCount(['messages' => fn ($messages) => $messages->where('role', 'user')]))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable()->limit(60),
                TextColumn::make('participant.name')->label(__('User')),
                TextColumn::make('messages_count')->label(__('Messages'))->numeric(),
                TextColumn::make('updated_at')->label(__('Last message'))->since()->sortable(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(fn (Conversation $record): string => self::participantName($record))
                ->description(fn (Conversation $record): ?string => $record->participant?->getAttribute('email'))
                ->icon(Heroicon::OutlinedUser)
                ->maxWidth(Width::FourExtraLarge)
                ->schema([
                    View::make('ai-chat::filament.transcript')->viewData(fn (Conversation $record): array => [
                        'name' => self::participantName($record),
                        // Ordered by id: laravel/ai keys messages with time-ordered UUIDv7.
                        'messages' => $record->messages()->whereIn('role', ['user', 'assistant'])->orderBy('id')->get(['id', 'role', 'content', 'steps', 'created_at']),
                    ]),
                ]),
        ]);
    }

    protected static function participantName(Conversation $record): string
    {
        return $record->participant?->getAttribute('name') ?? __('User');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConversations::route('/'),
            'view' => ViewConversation::route('/{record}'),
        ];
    }
}
