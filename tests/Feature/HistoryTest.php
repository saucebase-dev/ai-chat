<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Ai\ChatAgent;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_a_test_mode_chat_reopens_with_its_history(): void
    {
        config(['ai-chat.test_mode' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('ai-chat.stream').'?scenario=markdown', ['message' => 'Show me Markdown']);
        $response->streamedContent();
        $id = $response->headers->get('X-Conversation-Id');

        $this->actingAs($user)->get(route('ai-chat.show', $id))->assertInertia(fn ($page) => $page
            ->has('initialMessages', 2)
            ->where('initialMessages.0.parts.0.text', 'Show me Markdown')
            ->where('initialMessages.1.role', 'assistant')
            ->where('initialMessages.1.parts.0.text', fn (string $text) => str_contains($text, '| Plan | Messages |'))
        );
    }

    public function test_a_failed_test_mode_reply_stores_only_the_question(): void
    {
        config(['ai-chat.test_mode' => true]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('ai-chat.stream').'?scenario=failure', ['message' => 'Hello?']);
        $response->streamedContent();

        $this->actingAs($user)->get(route('ai-chat.show', $response->headers->get('X-Conversation-Id')))
            ->assertInertia(fn ($page) => $page->has('initialMessages', 1));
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
