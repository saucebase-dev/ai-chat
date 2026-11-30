<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Ai\ConversationTitleAgent;
use Modules\AiChat\Ai\Demo\Demos;
use Modules\AiChat\Jobs\GenerateConversationTitle;
use Modules\AiChat\Settings\AiChatSettings;
use Tests\TestCase;

/**
 * Test mode answers through a demo provider: the real agent, tools, storage
 * and stream, with replies read from `resources/demos/*.json`.
 */
class DemoProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai-chat.test_mode' => true]);
        Storage::fake('public');
        $this->withoutVite();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function frames(TestResponse $response): Collection
    {
        return collect(explode("\n\n", $response->streamedContent()))
            ->map(fn (string $line): mixed => json_decode(substr(trim($line), 6), true))
            ->filter(fn (mixed $frame): bool => is_array($frame))
            ->values();
    }

    protected function ask(string $demo, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hello?', 'model' => $demo]);
    }

    public function test_every_demo_file_ends_in_a_reply(): void
    {
        $this->assertNotEmpty(Demos::names());

        foreach (Demos::names() as $name) {
            $demo = Demos::load($name);

            $this->assertNotEmpty($demo['description'], $name);
            $this->assertSame('assistant', end($demo['messages'])['role'], $name);
        }
    }

    public function test_every_demo_heading_starts_its_own_line(): void
    {
        foreach (Demos::names() as $name) {
            foreach (Demos::load($name)['messages'] as $message) {
                foreach ($message['parts'] as $part) {
                    if ($part['type'] === 'text') {
                        $this->assertDoesNotMatchRegularExpression('/[^\n#]#{1,6} /', $part['text'], "{$name}: a heading runs on from the line before it");
                    }
                }
            }
        }
    }

    public function test_test_mode_offers_the_demos_as_models(): void
    {
        $this->actingAs(User::factory()->create())->get(route('ai-chat.index'))
            ->assertInertia(fn ($page) => $page
                ->where('models', fn (Collection $models) => $models->pluck('model')->sort()->values()->all() === collect(Demos::names())->sort()->values()->all())
                ->where('defaultModel', 'reply')
            );
    }

    public function test_a_demo_reply_streams_its_reasoning_and_text(): void
    {
        $frames = $this->frames($this->ask('reply'));

        $this->assertContains('reasoning-delta', $frames->pluck('type'));
        $this->assertStringContainsString('test mode', $frames->where('type', 'text-delta')->pluck('delta')->implode(''));
        $this->assertSame('finish', $frames->last()['type']);
    }

    public function test_the_tools_a_demo_calls_really_run(): void
    {
        $user = User::factory()->create(['email' => 'cook@example.com']);
        $frames = $this->frames($this->ask('steps', $user));

        $this->assertCount(2, $frames->where('type', 'tool-input-available'));

        $outputs = $frames->where('type', 'tool-output-available')->pluck('output');
        $this->assertStringContainsString('cook@example.com', $outputs->first());

        $image = json_decode($outputs->last(), true);
        $this->assertStringEndsWith('.png', $image['url']);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_a_search_demo_streams_its_sources(): void
    {
        $sources = $this->frames($this->ask('sources'))->where('type', 'source-url');

        $this->assertCount(3, $sources);
        $this->assertStringStartsWith('https://', $sources->first()['url']);
    }

    public function test_a_call_to_a_tool_that_does_not_exist_fails_that_step_only(): void
    {
        $frames = $this->frames($this->ask('tool_error'));

        $this->assertSame(1, $frames->where('type', 'tool-output-error')->count());
        $this->assertSame('finish', $frames->last()['type']);
    }

    public function test_a_failing_demo_never_leaks_the_provider_wording(): void
    {
        $body = $this->ask('failure')->streamedContent();

        $this->assertStringNotContainsString('org-EXAMPLE0000', $body);
        $this->assertStringContainsString('The assistant could not be reached', $body);
    }

    public function test_titles_come_from_the_demo_provider_too(): void
    {
        $user = User::factory()->create();
        $id = null;

        // The job names a chat from its third user message on.
        foreach (['A weekend in Lisbon', 'And the food?', 'Thanks!'] as $message) {
            $response = $this->actingAs($user)->post(route('ai-chat.stream'), array_filter(['message' => $message, 'model' => 'reply', 'conversation_id' => $id]));
            $response->streamedContent();
            $id = $response->headers->get('X-Conversation-Id');
        }

        Conversation::query()->whereKey($id)->update(['title' => 'Untitled']);
        (new GenerateConversationTitle($id, 3))->handle(app(ConversationTitleAgent::class));

        // The first line of the transcript only: the user's first message.
        $this->assertSame('A weekend in Lisbon', (string) Conversation::query()->findOrFail($id)->title);
    }

    public function test_production_never_offers_the_demos(): void
    {
        $this->app['env'] = 'production';

        $this->assertNotContains(Demos::PROVIDER, array_column(app(AiChatSettings::class)->available(), 'provider'));
        $this->assertFalse(config()->has('ai.providers.demo'));
    }
}
