<?php

namespace Modules\AiChat\Filament\Resources\Conversations\Pages;

use Filament\Resources\Pages\ViewRecord;
use Modules\AiChat\Filament\Resources\Conversations\ConversationResource;

class ViewConversation extends ViewRecord
{
    protected static string $resource = ConversationResource::class;

    public function getTitle(): string
    {
        return (string) $this->record->getAttribute('title');
    }
}
