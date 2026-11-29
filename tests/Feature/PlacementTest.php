<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Ai\Models\Conversation;
use Tests\TestCase;

/**
 * Where the chat list lives: `page` (default) gives the chat its own panel and the app a
 * "Chat" item; `sidebar` (a chat-first app) puts the list in the app sidebar instead.
 */
class PlacementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Any other page of the app.
        Route::middleware(['web', 'auth'])->get('/_placement-other', fn () => Inertia::render('Other'));
    }

    protected function chat(User $user, string $title): Conversation
    {
        return Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->id,
            'title' => $title,
        ]);
    }

    /** @return array<string, mixed> */
    protected function props(User $user, string $url): array
    {
        return $this->actingAs($user)->get($url)->assertOk()->viewData('page')['props'];
    }

    /** @return list<string> */
    protected function mainSlugs(array $props): array
    {
        return collect($props['navigation']['main'] ?? [])->pluck('slug')->all();
    }

    public function test_the_list_lives_on_the_chat_page_by_default(): void
    {
        config(['ai-chat.sessions' => 'page']);
        $user = User::factory()->create();
        $chat = $this->chat($user, 'Trip plans');

        $props = $this->props($user, route('ai-chat.show', $chat->id));

        $this->assertSame('page', $props['chat']['sessions_in']);
        $this->assertSame(['Trip plans'], collect($props['chat']['sessions']['data'])->pluck('title')->all());
        $this->assertContains('chat', $this->mainSlugs($props));
    }

    public function test_the_chat_item_stays_active_on_every_chat(): void
    {
        config(['ai-chat.sessions' => 'page']);
        $user = User::factory()->create();
        $chat = $this->chat($user, 'Trip plans');

        $item = collect($this->props($user, route('ai-chat.show', $chat->id))['navigation']['main'])->firstWhere('slug', 'chat');

        $this->assertTrue($item['active']);
        $this->assertSame(route('ai-chat.index'), $item['url']);
    }

    public function test_other_pages_skip_the_list_when_it_lives_on_the_chat_page(): void
    {
        config(['ai-chat.sessions' => 'page']);
        $user = User::factory()->create();
        $this->chat($user, 'Trip plans');

        $props = $this->props($user, '/_placement-other');

        $this->assertSame([], $props['chat']['sessions']['data']);
    }

    public function test_in_the_sidebar_the_list_is_on_every_page_and_there_is_no_chat_item(): void
    {
        config(['ai-chat.sessions' => 'sidebar']);
        $user = User::factory()->create();
        $this->chat($user, 'Trip plans');

        $props = $this->props($user, '/_placement-other');

        $this->assertSame('sidebar', $props['chat']['sessions_in']);
        $this->assertSame(['Trip plans'], collect($props['chat']['sessions']['data'])->pluck('title')->all());
        $this->assertNotContains('chat', $this->mainSlugs($props));
    }

    public function test_search_finds_the_users_own_chats_by_title(): void
    {
        $user = User::factory()->create();
        $this->chat($user, 'Trip plans for May');
        $this->chat($user, 'Tax questions');
        $this->chat(User::factory()->create(), 'Trip to Rome');

        $this->actingAs($user)->getJson(route('ai-chat.sessions.search', ['q' => 'trip']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Trip plans for May');
    }

    public function test_search_treats_wildcards_as_text(): void
    {
        $user = User::factory()->create();
        $this->chat($user, '100% done');
        $this->chat($user, 'Anything');

        $this->actingAs($user)->getJson(route('ai-chat.sessions.search', ['q' => '%']))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_search_needs_a_query(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('ai-chat.sessions.search'))->assertUnprocessable();
    }
}
