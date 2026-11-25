<?php

use Saucebase\Core\Facades\Navigation;
use Saucebase\Core\Navigation\Section;

Navigation::add('Chat', fn () => route('ai-chat.index'), function (Section $section) {
    $section->attributes([
        'group' => 'main',
        'slug' => 'ai-chat',
        'icon' => 'ai-chat',
        'order' => 2,
    ]);
});
