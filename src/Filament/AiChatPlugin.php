<?php

namespace Modules\AiChat\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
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

    public function boot(Panel $panel): void
    {
        //
    }
}
