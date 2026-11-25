<?php

use Modules\AiChat\Usage;
use Saucebase\Core\Facades\Capabilities;

// Monthly allowances a product can set. `type` tells the product form it is a limit. Unset: unlimited.
Capabilities::add('billing', [
    Usage::MESSAGES => [
        'label' => 'AI chat messages per month',
        'description' => 'How many messages a user can send the assistant each month. Unlimited: no cap.',
        'type' => 'limit',
    ],
    Usage::IMAGES => [
        'label' => 'AI images per month',
        'description' => 'How many images the assistant can generate for a user each month. Unlimited: no cap.',
        'type' => 'limit',
    ],
]);
