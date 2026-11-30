<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Http\Controllers\AiChatController;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * A chat of $count messages, "Message 1" the oldest, alternating user and assistant.
     */
    protected function longChat(User $user, int $count): string
    {
        $conversation = Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'title' => 'Long',
        ]);

        foreach (range(1, $count) as $n) {
            $conversation->messages()->create([
                // Spaced a millisecond apart: ids generated in the same millisecond have no set order.
                'id' => (string) Str::uuid7(now()->subSeconds(10)->addMilliseconds($n)),
                'participant_type' => $user->getMorphClass(),
                'participant_id' => $user->getKey(),
                'agent' => ChatAgent::class,
                'role' => $n % 2 ? 'user' : 'assistant',
                'content' => "Message {$n}",
                'attachments' => '[]',
                'tool_calls' => '[]',
                'tool_results' => '[]',
                'usage' => '[]',
                'meta' => '[]',
            ]);
        }

        return $conversation->id;
    }

    /** @param  list<array<string, mixed>>  $messages */
    protected function texts(array $messages): array
    {
        return array_map(fn (array $message): string => $message['parts'][0]['text'], $messages);
    }

    public function test_a_long_chat_opens_on_its_latest_messages(): void
    {
        $user = User::factory()->create();
        $id = $this->longChat($user, 120);

        $props = $this->actingAs($user)->get(route('ai-chat.show', $id))->viewData('page')['props'];

        $this->assertSame(array_map(fn ($n) => "Message {$n}", range(71, 120)), $this->texts($props['initialMessages']));
        $this->assertTrue($props['hasOlder']);
        $this->assertSame(AiChatController::MESSAGES_PER_PAGE, 50);
    }

    public function test_older_messages_load_a_page_at_a_time(): void
    {
        $user = User::factory()->create();
        $id = $this->longChat($user, 120);
        $first = $this->actingAs($user)->get(route('ai-chat.show', $id))->viewData('page')['props']['initialMessages'][0]['id'];

        $page = $this->actingAs($user)->getJson(route('ai-chat.history', ['conversation' => $id, 'before' => $first]))->assertOk();
        $this->assertSame(array_map(fn ($n) => "Message {$n}", range(21, 70)), $this->texts($page->json('messages')));
        $this->assertTrue($page->json('has_older'));

        $last = $this->actingAs($user)->getJson(route('ai-chat.history', ['conversation' => $id, 'before' => $page->json('messages.0.id')]));
        $this->assertSame(array_map(fn ($n) => "Message {$n}", range(1, 20)), $this->texts($last->json('messages')));
        $this->assertFalse($last->json('has_older'));
    }

    public function test_a_short_chat_has_nothing_older(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('ai-chat.show', $this->longChat($user, 4)))
            ->assertInertia(fn ($page) => $page->has('initialMessages', 4)->where('hasOlder', false));
    }

    public function test_no_one_else_reads_a_chats_history(): void
    {
        $id = $this->longChat(User::factory()->create(), 4);

        $this->actingAs(User::factory()->create())->getJson(route('ai-chat.history', ['conversation' => $id]))->assertNotFound();
    }

    public function test_a_test_mode_chat_reopens_with_its_history(): void
    {
        config(['ai-chat.test_mode' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('ai-chat.stream'), ['message' => 'Show me Markdown', 'model' => 'markdown']);
        $response->streamedContent();
        $id = $response->headers->get('X-Conversation-Id');

        $this->actingAs($user)->get(route('ai-chat.show', $id))->assertInertia(fn ($page) => $page
            ->has('initialMessages', 2)
            ->where('initialMessages.0.parts.0.text', 'Show me Markdown')
            ->where('initialMessages.1.role', 'assistant')
            ->where('initialMessages.1.parts.0.text', fn (string $text) => str_contains($text, '| Plan | Messages |'))
        );
    }

    public function test_a_failed_reply_stores_nothing_as_a_real_one(): void
    {
        config(['ai-chat.test_mode' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('ai-chat.stream'), ['message' => 'Hello?', 'model' => 'failure']);
        $response->streamedContent();

        $this->actingAs($user)->get(route('ai-chat.show', $response->headers->get('X-Conversation-Id')))
            ->assertInertia(fn ($page) => $page->has('initialMessages', 0));
    }

    public function test_a_reopened_chat_shows_its_generated_images(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'title' => 'Kites',
        ]);

        $row = fn (string $role, string $content, array $toolResults = []) => $conversation->messages()->create([
            'id' => (string) Str::uuid7(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'agent' => ChatAgent::class,
            'role' => $role,
            'content' => $content,
            'attachments' => '[]',
            'tool_calls' => '[]',
            'tool_results' => json_encode($toolResults),
            'usage' => '[]',
            'meta' => '[]',
        ]);

        $row('user', 'Draw a red kite');
        $row('assistant', 'Here is your kite.', [[
            'id' => 'call-1',
            'name' => 'generate_image',
            'arguments' => ['prompt' => 'A red kite'],
            'result' => json_encode(['url' => '/storage/ai-chat/images/1/2026-11/kite.png', 'prompt' => 'A red kite']),
            'result_id' => null,
        ]]);

        $this->actingAs($user)->get(route('ai-chat.show', $conversation->id))->assertInertia(fn ($page) => $page
            ->has('initialMessages', 2)
            ->where('initialMessages.1.parts.0.type', 'tool-generate_image')
            ->where('initialMessages.1.parts.0.state', 'output-available')
            ->where('initialMessages.1.parts.0.output', fn (string $output) => str_contains($output, 'kite.png'))
            ->where('initialMessages.1.parts.1.text', 'Here is your kite.')
        );
    }
}
