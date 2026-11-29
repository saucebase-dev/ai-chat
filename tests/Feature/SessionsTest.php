<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Modules\AiChat\Ai\ConversationTitleAgent;
use Modules\AiChat\Jobs\GenerateConversationTitle;
use Modules\AiChat\Sessions;
use Tests\TestCase;

class SessionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['ai-chat.test_mode' => true]);
        Queue::fake();
    }

    protected function tearDown(): void
    {
        ignore_user_abort(false);
        set_time_limit(0);

        parent::tearDown();
    }

    /**
     * Send one message and play the stream through, as the browser would.
     */
    protected function send(User $user, string $message, array $extra = []): string
    {
        $response = $this->actingAs($user)->post(route('ai-chat.stream'), ['message' => $message, 'model' => 'reply', ...$extra]);
        $response->streamedContent();

        return $response->headers->get('X-Conversation-Id');
    }

    /** @return list<string> role: content, oldest first */
    protected function transcript(string $id): array
    {
        return ConversationMessage::query()->where('conversation_id', $id)->orderBy('id')->get()
            ->map(fn (ConversationMessage $m): string => $m->getAttribute('role').': '.$m->getAttribute('content'))
            ->all();
    }

    public function test_asking_again_replaces_the_last_answer_instead_of_adding_a_turn(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'First question');
        $this->send($user, 'Second question', ['conversation_id' => $id]);

        $this->send($user, 'Second question', ['conversation_id' => $id, 'regenerate' => true]);

        $roles = $this->transcript($id);
        $this->assertCount(4, $roles);
        $this->assertSame(['user: First question', 'user: Second question'], array_values(array_filter($roles, fn ($r) => str_starts_with($r, 'user: '))));
    }

    public function test_asking_again_keeps_the_old_answer_when_the_new_one_fails(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'Question');
        $before = $this->transcript($id);

        $this->send($user, 'Question', ['conversation_id' => $id, 'regenerate' => true, 'model' => 'failure']);

        $this->assertSame($before, $this->transcript($id));
    }

    public function test_trying_again_after_a_failed_reply_keeps_the_turn_before_it(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'First question');
        $this->send($user, 'Second question', ['conversation_id' => $id, 'model' => 'failure']);

        // The failed turn was never stored: retrying it must not replace the first one.
        $this->send($user, 'Second question', ['conversation_id' => $id, 'regenerate' => true]);

        $users = array_values(array_filter($this->transcript($id), fn ($r) => str_starts_with($r, 'user: ')));
        $this->assertSame(['user: First question', 'user: Second question'], $users);
    }

    public function test_the_reply_is_kept_when_the_user_stops_it(): void
    {
        $user = User::factory()->create();

        $this->send($user, 'Hello');

        // Stop aborts the browser's request; PHP would end at its next write and store nothing.
        $this->assertSame(1, ignore_user_abort());
    }

    public function test_a_long_reply_outlives_the_default_time_limit(): void
    {
        $user = User::factory()->create();
        set_time_limit(30);

        $this->send($user, 'Hello');

        // PHP's default 30 seconds ends a long answer mid-stream, before anything is stored.
        $this->assertSame('300', ini_get('max_execution_time'));
    }

    public function test_a_user_renames_their_chat_without_moving_it_in_the_list(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'Hello');
        $updated = Conversation::find($id)->updated_at;
        $this->travel(5)->minutes();

        $this->actingAs($user)->patch(route('ai-chat.update', $id), ['title' => '  Trip plans  '])->assertRedirect();

        $conversation = Conversation::find($id);
        $this->assertSame('Trip plans', $conversation->title);
        $this->assertEquals($updated, $conversation->updated_at);
    }

    public function test_a_renamed_chat_keeps_its_title_when_a_new_one_is_generated(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'One');
        $this->send($user, 'Two', ['conversation_id' => $id]);
        $this->send($user, 'Three', ['conversation_id' => $id]);
        $this->actingAs($user)->patch(route('ai-chat.update', $id), ['title' => 'Mine']);

        (new GenerateConversationTitle($id, 3))->handle(app(ConversationTitleAgent::class));

        $this->assertSame('Mine', Conversation::find($id)->title);
    }

    public function test_a_user_pins_and_unpins_a_chat_without_moving_it_in_the_list(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'Hello');
        $updated = Conversation::find($id)->updated_at;
        $this->travel(5)->minutes();

        $this->actingAs($user)->patch(route('ai-chat.update', $id), ['pinned' => true])->assertRedirect()->assertSessionHasNoErrors();

        $conversation = Conversation::find($id);
        $this->assertNotNull($conversation->pinned_at);
        $this->assertEquals($updated, $conversation->updated_at);
        $this->actingAs($user)->get(route('ai-chat.index'))->assertInertia(fn ($page) => $page
            ->whereNot('chat.sessions.data.0.pinned_at', null)
        );

        $this->actingAs($user)->patch(route('ai-chat.update', $id), ['pinned' => false]);

        $this->assertNull(Conversation::find($id)->pinned_at);
    }

    public function test_a_title_is_required_and_short(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'Hello');

        $this->actingAs($user)->patch(route('ai-chat.update', $id), ['title' => ' '])->assertSessionHasErrors('title');
        $this->actingAs($user)->patch(route('ai-chat.update', $id), ['title' => str_repeat('a', 101)])->assertSessionHasErrors('title');
    }

    public function test_a_user_deletes_their_chat_and_its_messages(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'Hello');

        $this->actingAs($user)->delete(route('ai-chat.destroy', $id))->assertRedirect(route('ai-chat.index'));

        $this->assertNull(Conversation::find($id));
        $this->assertSame(0, ConversationMessage::query()->where('conversation_id', $id)->count());
    }

    public function test_deleting_another_chat_stays_on_the_one_open(): void
    {
        $user = User::factory()->create();
        $open = $this->send($user, 'Open');
        $other = $this->send($user, 'Other');

        $this->actingAs($user)->from(route('ai-chat.show', $open))
            ->delete(route('ai-chat.destroy', $other))
            ->assertRedirect(route('ai-chat.show', $open));

        $this->actingAs($user)->from(route('ai-chat.show', $other))
            ->delete(route('ai-chat.destroy', $open))
            ->assertRedirect(route('ai-chat.show', $other));
    }

    public function test_deleting_the_open_chat_goes_to_a_new_one(): void
    {
        $user = User::factory()->create();
        $id = $this->send($user, 'Open');

        $this->actingAs($user)->from(route('ai-chat.show', $id))
            ->delete(route('ai-chat.destroy', $id))
            ->assertRedirect(route('ai-chat.index'));
    }

    public function test_no_one_else_can_rename_or_delete_a_chat(): void
    {
        $id = $this->send(User::factory()->create(), 'Mine');
        $other = User::factory()->create();

        $this->actingAs($other)->patch(route('ai-chat.update', $id), ['title' => 'Theirs'])->assertNotFound();
        $this->actingAs($other)->delete(route('ai-chat.destroy', $id))->assertNotFound();
        $this->assertNotNull(Conversation::find($id));
    }

    /**
     * $count chats for the user, chat 1 the newest, a minute apart.
     *
     * @return list<string> ids, newest first
     */
    protected function chats(User $user, int $count): array
    {
        return collect(range(1, $count))->map(function (int $n) use ($user): string {
            $conversation = Conversation::create([
                'id' => (string) Str::uuid(),
                'participant_type' => $user->getMorphClass(),
                'participant_id' => $user->getKey(),
                'title' => "Chat {$n}",
            ]);
            $conversation->timestamps = false;
            $conversation->forceFill(['updated_at' => now()->subMinutes($n)])->save();

            return $conversation->id;
        })->all();
    }

    /** @return array{data: list<array<string, mixed>>, has_more: bool} */
    protected function sidebar(User $user): array
    {
        return $this->actingAs($user)->get(route('ai-chat.index'))->viewData('page')['props']['chat']['sessions'];
    }

    public function test_the_sidebar_gets_the_newest_chats_and_every_pinned_one(): void
    {
        $user = User::factory()->create();
        $ids = $this->chats($user, Sessions::PER_PAGE + 2);
        Conversation::whereKey(end($ids))->update(['pinned_at' => now()]);

        $sessions = $this->sidebar($user);

        $this->assertSame([end($ids), ...array_slice($ids, 0, Sessions::PER_PAGE)], array_column($sessions['data'], 'id'));
        $this->assertTrue($sessions['has_more']);
    }

    public function test_show_more_adds_the_next_chats_and_keeps_them_on_every_page(): void
    {
        $user = User::factory()->create();
        $ids = $this->chats($user, Sessions::PER_PAGE + 2);

        $this->actingAs($user)->post(route('ai-chat.sessions.more'))->assertRedirect();

        $sessions = $this->sidebar($user);
        $this->assertSame($ids, array_column($sessions['data'], 'id'));
        $this->assertFalse($sessions['has_more']);
        $this->assertCount(Sessions::PER_PAGE + 2, $this->sidebar($user)['data']);
    }

    public function test_the_list_carries_when_each_chat_was_last_active(): void
    {
        $user = User::factory()->create();
        $this->send($user, 'Hello');

        $this->actingAs($user)->get(route('ai-chat.index'))->assertInertia(fn ($page) => $page
            ->has('chat.sessions.data.0.updated_at')
        );
    }
}
