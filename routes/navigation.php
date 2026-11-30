<?php

use Saucebase\Core\Facades\Navigation;
use Saucebase\Core\Navigation\Section;

// With `ai-chat.sessions` = `sidebar` the list leads the app sidebar instead (resources/js/vue/app.ts).
Navigation::addWhen(
    fn () => config('ai-chat.sessions') === 'page',
    'Chat',
    fn () => route('ai-chat.index'),
    function (Section $section) {
        $section->attributes([
            'group' => 'main',
            'slug' => 'chat',
            'icon' => 'chat',
            'order' => 20,
            // Active on every chat, not only on /chat.
            'active' => fn () => request()->routeIs('ai-chat.*'),
        ]);
    }
);
