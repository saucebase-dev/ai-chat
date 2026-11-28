<?php

return [

    /*
    | Answer through the demo provider (replies from resources/demos) instead of
    | a real model, so the chat can be
    | worked on without a provider key or tokens. Refused in production whatever
    | this says: invented answers for real users are worse than an outage.
    */
    'test_mode' => (bool) env('AI_CHAT_TEST_MODE', false),

    /*
    | Where generate_image sends its prompts. Null: laravel/ai's defaults
    | (`ai.default_for_images`, which is Gemini). Quality: low, medium or high.
    */
    'images' => [
        'provider' => env('AI_CHAT_IMAGE_PROVIDER'),
        'model' => env('AI_CHAT_IMAGE_MODEL'),
        'quality' => env('AI_CHAT_IMAGE_QUALITY'),
    ],

];
