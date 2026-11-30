<?php

namespace Modules\AiChat\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Modules\AiChat\Filament\Pages\AiChatSettings;
use Modules\AiChat\Filament\Resources\Conversations\ConversationResource;
use Saucebase\Core\Filament\ModulePlugin;

class AiChatPlugin implements Plugin
{
    use ModulePlugin;

    public function getModuleName(): string
    {
        return 'AiChat';
    }

    public function getId(): string
    {
        return 'aichat';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([AiChatSettings::class])->resources([ConversationResource::class]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
