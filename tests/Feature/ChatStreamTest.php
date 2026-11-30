<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Ai\Ai;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Ai\ChatAgent;
use RuntimeException;
use Tests\TestCase;

class ChatStreamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pages render the Vite tags; tests must not need a build.
        $this->withoutVite();

        // A local .env may turn test mode on; these tests need the agent.
        config(['ai-chat.test_mode' => false]);
    }

    public function test_guests_cannot_reach_the_chat_page(): void
    {
        $this->get(route('ai-chat.index'))->assertRedirect(route('login'));
    }

    public function test_guests_cannot_stream_a_message(): void
    {
        $response = $this->post(route('ai-chat.stream'), ['message' => 'Hello']);

        $response->assertRedirect(route('login'));

        // The chat page detects an expired session via `response.redirected`,
        // because fetch follows the redirect and would otherwise hand the SDK a
        // 200 containing the login page. If this ever became a 200 or a JSON
        // error, that detection would silently stop working.
        $this->assertTrue($response->isRedirect());
    }

    public function test_chat_page_renders_for_an_authenticated_user(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('ai-chat.index'));

        $response->assertOk();
        $response->assertInertia(
            // Module pages resolve through module-loader.js, not PHP, so the
            // Inertia view finder cannot confirm they exist. Skip that check.
            fn ($page) => $page->component('AiChat::Index', false)->has('initialMessages', 0)
        );
    }

    public function test_it_streams_a_reply_using_the_vercel_protocol(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Hello from the assistant.']);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hi there']);

        $response->assertOk();
        $response->assertHeader('content-type', 'text/event-stream; charset=utf-8');
        $response->assertHeader('x-vercel-ai-ui-message-stream', 'v1');
        // nginx (Herd, Forge) buffers responses by default: the reply would arrive in one piece.
        $response->assertHeader('X-Accel-Buffering', 'no');

        $stream = $response->streamedContent();

        $this->assertStringContainsString('data: [DONE]', $stream);
        $this->assertSame('Hello from the assistant.', $this->textFrom($stream));

        Ai::assertAgentWasPrompted(ChatAgent::class, 'Hi there');
    }

    public function test_a_provider_failure_stays_inside_the_stream(): void
    {
        // Thrown while the stream is being iterated, which is where a real
        // provider failure lands -- after the response headers have gone out.
        Ai::fakeAgent(ChatAgent::class, fn () => throw new RuntimeException('Incorrect API key provided: sk-abc.'));

        $response = $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hi there']);

        // 200, because the headers were committed before the provider was
        // reached. The protocol carries the error in a frame instead.
        $response->assertOk();
        $response->assertHeader('content-type', 'text/event-stream; charset=utf-8');

        $stream = $response->streamedContent();

        $this->assertStringContainsString('"type":"error"', $stream);
        $this->assertStringContainsString('data: [DONE]', $stream);

        // Letting it escape the generator made Laravel render a whole HTML
        // error page over the top of the stream, which is what sent nginx a
        // second set of headers and produced the duplicate Date warning.
        $this->assertStringNotContainsString('<!DOCTYPE html>', $stream);

        // The provider names keys and account state in its errors.
        $this->assertStringNotContainsString('sk-abc', $stream);
    }

    public function test_the_reply_is_persisted_against_the_user(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Stored reply.']);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('ai-chat.stream'), ['message' => 'Remember this'])
            ->streamedContent();

        $this->assertDatabaseHas('agent_conversations', [
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
        ]);

        $this->assertDatabaseHas('agent_conversation_messages', [
            'role' => 'user',
            'content' => 'Remember this',
        ]);
    }

    /**
     * Reassemble the assistant's reply from the protocol's text-delta frames.
     */
    protected function textFrom(string $stream): string
    {
        return collect(explode("\n", $stream))
            ->filter(fn (string $line): bool => str_starts_with($line, 'data: {'))
            ->map(fn (string $line): array => json_decode(substr($line, 6), true) ?? [])
            ->where('type', 'text-delta')
            ->pluck('delta')
            ->implode('');
    }

    public function test_a_message_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => ''])
            ->assertSessionHasErrors('message');
    }

    public function test_guests_cannot_open_a_conversation(): void
    {
        $this->get(route('ai-chat.show', 'anything'))->assertRedirect(route('login'));
    }

    public function test_a_new_chat_reports_its_conversation_id(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Reply.']);

        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('ai-chat.stream'), ['message' => 'First message']);

        $response->assertOk();

        // The browser has no other way to learn the id of a chat it just
        // started, and needs it to move onto /chat/{id}.
        $id = $response->headers->get('X-Conversation-Id');

        $this->assertNotNull($id);
        $this->assertDatabaseHas('agent_conversations', [
            'id' => $id,
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'title' => 'First message',
        ]);
    }

    public function test_a_user_can_read_one_of_their_conversations_as_json(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Stored reply.']);

        $user = User::factory()->create();
        $conversationId = $this->sendMessages($user, ['Remember this']);

        $response = $this->actingAs($user)->getJson(route('ai-chat.messages', $conversationId));

        $response->assertOk();
        $response->assertJsonPath('id', $conversationId);
        $response->assertJsonPath('messages.0.role', 'user');
        $response->assertJsonPath('messages.0.text', 'Remember this');
        $response->assertJsonCount(2, 'messages');
    }

    public function test_a_user_cannot_read_another_users_conversation_as_json(): void
    {
        $conversation = $this->conversationFor(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->getJson(route('ai-chat.messages', $conversation->id))
            ->assertNotFound();
    }

    public function test_guests_cannot_read_a_conversation_as_json(): void
    {
        $this->get(route('ai-chat.messages', 'anything'))->assertRedirect(route('login'));
    }

    public function test_an_existing_conversation_restores_its_history(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Stored reply.']);

        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('ai-chat.stream'), ['message' => 'Remember this']);
        $response->streamedContent();

        $id = $response->headers->get('X-Conversation-Id');

        $this->actingAs($user)
            ->get(route('ai-chat.show', $id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('AiChat::Index', false)
                ->where('conversationId', $id)
                ->has('initialMessages', 2)
            );
    }

    public function test_a_user_cannot_open_another_users_conversation(): void
    {
        $conversation = $this->conversationFor(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->get(route('ai-chat.show', $conversation->id))
            ->assertNotFound();
    }

    public function test_a_user_cannot_stream_into_another_users_conversation(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Reply.']);

        $conversation = $this->conversationFor(User::factory()->create());

        $this->actingAs(User::factory()->create())->post(route('ai-chat.stream'), [
            'message' => 'Hello',
            'conversation_id' => $conversation->id,
        ])->assertNotFound();

        $this->assertDatabaseMissing('agent_conversation_messages', [
            'conversation_id' => $conversation->id,
        ]);
    }

    public function test_streaming_into_an_unknown_conversation_is_rejected(): void
    {
        Ai::fakeAgent(ChatAgent::class, ['Reply.']);

        $this->actingAs(User::factory()->create())->post(route('ai-chat.stream'), [
            'message' => 'Hello',
            'conversation_id' => 'not-a-conversation',
        ])->assertNotFound();
    }

    public function test_the_session_list_only_contains_your_own_conversations(): void
    {
        $user = User::factory()->create();

        $this->conversationFor($user, 'Mine');
        $this->conversationFor(User::factory()->create(), 'Theirs');

        $this->actingAs($user)
            ->get(route('ai-chat.index'))
            ->assertInertia(fn ($page) => $page
                ->has('chat.sessions.data', 1)
                ->where('chat.sessions.data.0.title', 'Mine')
            );
    }

    public function test_in_the_app_sidebar_the_session_list_is_shared_on_every_signed_in_page(): void
    {
        config(['ai-chat.sessions' => 'sidebar']);
        $user = User::factory()->create();
        $this->conversationFor($user, 'Mine');

        // The history lives in the app sidebar, which every signed-in page renders.
        Route::middleware(['web', 'auth'])->get('/some-app-page', fn () => Inertia::render('Somewhere'));

        $this->actingAs($user)
            ->get('/some-app-page')
            ->assertInertia(fn ($page) => $page->where('chat.sessions.data.0.title', 'Mine'));
    }

    /**
     * Create a conversation owned by the given user.
     */
    protected function conversationFor(object $user, string $title = 'A chat'): Conversation
    {
        return Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'title' => $title,
        ]);
    }

    /**
     * @param  list<string>  $messages
     */
    protected function sendMessages(object $user, array $messages, ?string $conversationId = null): string
    {
        foreach ($messages as $message) {
            $response = $this->actingAs($user)->post(route('ai-chat.stream'), array_filter([
                'message' => $message,
                'conversation_id' => $conversationId,
            ]));

            $response->assertOk();
            $response->streamedContent();
            $conversationId ??= $response->headers->get('X-Conversation-Id');
        }

        $this->assertNotNull($conversationId);

        return $conversationId;
    }
}
