<?php

use Saucebase\Core\Facades\Navigation;
use Saucebase\Core\Navigation\Section;

/*
|--------------------------------------------------------------------------
| AiChat Module Navigation
|--------------------------------------------------------------------------
|
| Define AiChat module navigation items here.
| These items will be loaded automatically when the module is enabled.
|
*/

Navigation::add('AiChat', fn () => route('ai-chat.index'), function (Section $section) {
    $section->attributes([
        'group' => 'main',
        'slug' => 'ai-chat',
        'icon' => 'ai-chat',
        'badge' => [
            'content' => 'New',
            'variant' => 'info',
        ],
    ]);
});
