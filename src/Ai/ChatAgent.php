<?php

namespace Modules\AiChat\Ai;

use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\RemembersConversations as RemembersConversationsContract;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\WebSearch;
use Modules\AiChat\Ai\Tools\AboutMyAccount;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\AiChat\Settings\AiChatSettings;
use Stringable;

/**
 * The assistant behind the chat page. A call to a tool that doesn't exist fails
 * that call and tells the model which tools there are, instead of ending the reply.
 */
#[MaxSteps(8)]
#[RepairToolCalls]
class ChatAgent implements Agent, HasTools, RemembersConversationsContract
{
    use Promptable, RemembersConversations;

    /**
     * @param  Model|null  $user  Who is chatting. Tools act on this user only, never on one the model names.
     */
    public function __construct(protected ?Model $user = null) {}

    public function instructions(): Stringable|string
    {
        $app = config('app.name');
        $extra = trim(app(AiChatSettings::class)->instructions);

        return trim(<<<TEXT
        You are the assistant inside {$app}. Answer clearly and briefly, in the language the user writes in.
        Use Markdown for lists, tables and code. Never invent facts about the user or their account: look them up with about_my_account.

        {$extra}
        TEXT);
    }

    /**
     * @return iterable<Tool>
     */
    public function tools(): iterable
    {
        // Provider-hosted: it streams no parts, so the browser never sees a search step.
        $tools = [new WebSearch];

        if ($this->user !== null) {
            $tools[] = new AboutMyAccount($this->user);
            $tools[] = new GenerateImage($this->user);
        }

        return $tools;
    }
}
