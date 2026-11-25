<?php

namespace Modules\AiChat\Filament\Resources\Conversations\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\AiChat\Filament\Resources\Conversations\ConversationResource;

class ListConversations extends ListRecords
{
    protected static string $resource = ConversationResource::class;
}
