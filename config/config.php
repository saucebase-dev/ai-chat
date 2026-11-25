<?php

return [

    /*
    | Answer with canned replies instead of calling the model, so the chat can be
    | worked on without a provider key or tokens. Refused in production whatever
    | this says: invented answers for real users are worse than an outage.
    */
    'test_mode' => (bool) env('AI_CHAT_TEST_MODE', false),

];
