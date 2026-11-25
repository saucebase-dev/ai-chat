<?php

namespace Modules\AiChat\Ai;

use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\RemembersConversations as RemembersConversationsContract;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The assistant behind the chat page.
 */
#[MaxSteps(8)]
class ChatAgent implements Agent, HasTools, RemembersConversationsContract
{
    use Promptable, RemembersConversations;

    public function instructions(): Stringable|string
    {
        $app = config('app.name');

        return <<<TEXT
        You are the assistant inside {$app}. Answer clearly and briefly, in the language the user writes in.
        Use Markdown for lists, tables and code. Never invent facts about the user or their account.
        TEXT;
    }

    /**
     * @return iterable<Tool>
     */
    public function tools(): iterable
    {
        return [];
    }
}
