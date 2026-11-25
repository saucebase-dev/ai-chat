<?php

namespace Modules\AiChat\Testing;

use Generator;
use Modules\AiChat\Ai\Tools\AboutMyAccount;
use Modules\AiChat\Ai\Tools\GenerateImage;

/**
 * Replies the assistant never gave, for working on the chat without a provider.
 *
 * The frames copy the shapes in `Laravel\Ai\Streaming\Events\*`, so the browser
 * cannot tell them from a real stream. `CannedRepliesTest` holds them against
 * those classes, so a protocol change fails a test instead of going stale.
 */
class CannedReplies
{
    /**
     * Every scenario, and what each one exists to put on screen.
     */
    public const array SCENARIOS = [
        'reply' => 'a short answer after some reasoning',
        'markdown' => 'a list, a table and a code block',
        'account' => 'the account tool, then an answer from it',
        'image' => 'a generated image',
        'tool_error' => 'a tool that failed',
        'failure' => 'no reply at all',
    ];

    public function __construct(protected string $messageId) {}

    /**
     * Pick a scenario at random, or return the one that was asked for.
     */
    public static function pick(?string $scenario = null): string
    {
        return isset(self::SCENARIOS[$scenario])
            ? $scenario
            : (string) array_rand(self::SCENARIOS);
    }

    /**
     * The frames one scenario streams, in order.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function frames(string $scenario): Generator
    {
        yield ['type' => 'start', 'messageId' => $this->messageId];

        yield from match ($scenario) {
            'markdown' => $this->markdown(),
            'account' => $this->account(),
            'image' => $this->image(),
            'tool_error' => $this->toolError(),
            'failure' => $this->failure(),
            default => $this->reply(),
        };

        // A reply that never arrived does not get a 'finish'.
        if ($scenario !== 'failure') {
            yield ['type' => 'finish'];
        }
    }

    protected function reply(): Generator
    {
        yield from $this->thinking('**Reading the question** — a greeting, so a short answer will do.');

        yield from $this->prose('Hi! I am running in test mode, so this answer is canned. Ask me anything to see how the chat looks.');
    }

    protected function markdown(): Generator
    {
        yield from $this->prose(<<<'MD'
        Here is what Markdown looks like in the chat:

        - **Bold** and *italic* text
        - `inline code`

        | Plan | Messages |
        | --- | --- |
        | Free | 50 |
        | Pro | 2,000 |

        ```php
        echo 'Hello from a code block';
        ```
        MD);
    }

    protected function account(): Generator
    {
        yield from $this->thinking('**Checking the account** — the question is about their plan.');

        yield from $this->tool(AboutMyAccount::NAME, [], json_encode([
            'name' => 'Chef',
            'email' => 'chef@example.com',
            'member_since' => '2026-01-15',
            'plan' => ['name' => 'Pro', 'paid' => true, 'limits' => ['ai_chat_messages' => 2000]],
        ], JSON_THROW_ON_ERROR));

        yield from $this->prose('You are on the **Pro** plan, with 2,000 chat messages a month.');
    }

    protected function image(): Generator
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512"><rect width="512" height="512" fill="#1e293b"/><circle cx="256" cy="200" r="90" fill="#f59e0b"/><rect y="330" width="512" height="182" fill="#0f766e"/></svg>';

        yield from $this->tool(GenerateImage::NAME, ['prompt' => 'A sunset over a calm sea'], json_encode([
            'url' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'prompt' => 'A sunset over a calm sea',
        ], JSON_THROW_ON_ERROR));

        yield from $this->prose('Here is a sunset over a calm sea.');
    }

    protected function toolError(): Generator
    {
        yield ['type' => 'tool-input-available', 'toolCallId' => 'call-error', 'toolName' => GenerateImage::NAME, 'input' => []];
        yield ['type' => 'tool-output-error', 'toolCallId' => 'call-error', 'errorText' => 'The tool could not be reached.'];

        yield from $this->prose('That tool is not answering just now. Try again in a minute.');
    }

    protected function failure(): Generator
    {
        yield from $this->thinking('**Preparing to answer** — and then the provider gives out.');

        // The sort of message a provider sends, so the controller's sanitiser is
        // exercised too: this text must never reach the browser.
        yield ['type' => 'error', 'errorText' => 'Rate limit reached for model in organization org-EXAMPLE0000 on requests per day (RPD): Limit 50, Used 50.'];
    }

    /**
     * A reasoning block, streamed in pieces the way the model sends it.
     *
     * @return Generator<int, array<string, mixed>>
     */
    protected function thinking(string $text): Generator
    {
        $id = $this->messageId.'-reasoning';

        yield ['type' => 'reasoning-start', 'id' => $id];

        foreach ($this->pieces($text) as $piece) {
            yield ['type' => 'reasoning-delta', 'id' => $id, 'delta' => $piece];
        }

        yield ['type' => 'reasoning-end', 'id' => $id];
    }

    /**
     * A tool call and its result.
     *
     * @param  array<string, mixed>  $input
     * @return Generator<int, array<string, mixed>>
     */
    protected function tool(string $name, array $input, string $output): Generator
    {
        $id = 'call-'.$name;

        yield ['type' => 'tool-input-available', 'toolCallId' => $id, 'toolName' => $name, 'input' => $input];
        yield ['type' => 'tool-output-available', 'toolCallId' => $id, 'output' => $output];
    }

    /**
     * The reply itself, streamed a few words at a time.
     *
     * @return Generator<int, array<string, mixed>>
     */
    protected function prose(string $text): Generator
    {
        yield ['type' => 'text-start', 'id' => $this->messageId];

        foreach ($this->pieces($text) as $piece) {
            yield ['type' => 'text-delta', 'id' => $this->messageId, 'delta' => $piece];
        }

        yield ['type' => 'text-end', 'id' => $this->messageId];
    }

    /**
     * Break text into delta-sized pieces, keeping the spaces.
     *
     * @return list<string>
     */
    protected function pieces(string $text): array
    {
        return preg_split('/(?<= )/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
    }
}
