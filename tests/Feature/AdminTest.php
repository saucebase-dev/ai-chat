<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Ai\Ai;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Livewire\Livewire;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Database\Seeders\DatabaseSeeder;
use Modules\AiChat\Filament\Pages\AiChatSettings as SettingsPage;
use Modules\AiChat\Filament\Resources\Conversations\ConversationResource;
use Modules\AiChat\Settings\AiChatSettings;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pages render the Vite tags; tests must not need a build.
        $this->withoutVite();

        config(['ai-chat.test_mode' => false]);
        // Only models whose provider has a key are offered; these rows use the default provider.
        config(['ai.providers.'.config('ai.default').'.key' => 'test-key']);
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * @param  list<array{label: string, provider: ?string, model: string}>  $models
     */
    protected function offer(array $models, ?string $default = null, string $instructions = ''): void
    {
        $settings = app(AiChatSettings::class);
        $settings->models = $models;
        $settings->default_model = $default;
        $settings->instructions = $instructions;
        $settings->save();
    }

    protected function manager(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['access admin panel', 'manage ai chat']);

        return $user;
    }

    public function test_a_fresh_install_has_no_instructions_and_no_saved_keys(): void
    {
        $settings = app(AiChatSettings::class);

        $this->assertSame('', $settings->instructions);
        $this->assertSame([], $settings->api_keys);
    }

    public function test_the_admins_instructions_reach_the_agent(): void
    {
        $this->offer([], instructions: 'Always answer like a pirate.');

        $this->assertStringContainsString('Always answer like a pirate.', (string) (new ChatAgent)->instructions());
    }

    public function test_the_chat_page_lists_the_offered_models(): void
    {
        $this->offer([['label' => 'Fast', 'provider' => null, 'model' => 'fast-1'], ['label' => 'Smart', 'provider' => null, 'model' => 'smart-1']], default: 'smart-1');

        $this->actingAs(User::factory()->create())
            ->get(route('ai-chat.index'))
            ->assertInertia(fn ($page) => $page
                ->where('models', [['label' => 'Fast', 'model' => 'fast-1'], ['label' => 'Smart', 'model' => 'smart-1']])
                ->where('defaultModel', 'smart-1')
            );
    }

    public function test_the_chosen_model_answers(): void
    {
        $this->offer([['label' => 'Smart', 'provider' => null, 'model' => 'smart-1']]);
        // The fake hands the closure (prompt, attachments, provider, model).
        Ai::fakeAgent(ChatAgent::class, fn ($prompt, $attachments, $provider, string $model): string => "answered by {$model}");

        $stream = $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hi', 'model' => 'smart-1'])
            ->streamedContent();

        $this->assertStringContainsString('smart-1', $stream);
    }

    public function test_a_model_that_is_not_offered_is_refused(): void
    {
        $this->offer([['label' => 'Smart', 'provider' => null, 'model' => 'smart-1']]);

        $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hi', 'model' => 'expensive-9'])
            ->assertSessionHasErrors('model');
    }

    public function test_the_settings_page_groups_its_settings(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(SettingsPage::class)
            ->assertSeeInOrder(['Models', 'Assistant', 'Images', 'WebMCP'])
            ->assertDontSee('Test mode is on');
    }

    public function test_the_settings_page_says_when_test_mode_offers_the_demos_instead(): void
    {
        config(['ai-chat.test_mode' => true]);
        $this->actingAs($this->manager());

        Livewire::test(SettingsPage::class)->assertSee('Test mode is on');
    }

    public function test_managers_can_save_the_settings(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(SettingsPage::class)
            ->fillForm([
                'instructions' => 'Be brief.',
                'providers' => [['provider' => 'openai', 'key' => '', 'forget_key' => false, 'models' => [['label' => 'Smart', 'model' => 'smart-1']]]],
                'default_model' => 'smart-1',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = new AiChatSettings;
        $this->assertSame('Be brief.', $settings->instructions);
        $this->assertSame('smart-1', $settings->default_model);
        $this->assertSame('openai', $settings->models[0]['provider']);
    }

    public function test_panel_access_alone_does_not_reach_the_chat_admin(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('access admin panel');

        $this->actingAs($user)->get(SettingsPage::getUrl())->assertForbidden();
        $this->actingAs($user)->get(ConversationResource::getUrl())->assertForbidden();
    }

    public function test_managers_can_read_a_conversation(): void
    {
        $owner = User::factory()->create(['name' => 'Ada']);
        $conversation = Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $owner->getMorphClass(),
            'participant_id' => $owner->getKey(),
            'title' => 'Launch email',
        ]);
        $conversation->messages()->create([
            'id' => (string) Str::uuid(),
            'participant_type' => $owner->getMorphClass(),
            'participant_id' => $owner->getKey(),
            'agent' => ChatAgent::class,
            'role' => 'user',
            'content' => 'Draft our launch email',
            'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => [], 'status' => MessageStatus::Completed,
        ]);

        $this->actingAs($this->manager());

        $this->get(ConversationResource::getUrl())->assertOk()->assertSee('Launch email')->assertSee('Ada');
        $this->get(ConversationResource::getUrl('view', ['record' => $conversation]))->assertOk()->assertSee('Draft our launch email');
    }

    public function test_a_conversation_reads_as_a_chat_with_its_images(): void
    {
        $owner = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
        $conversation = Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $owner->getMorphClass(),
            'participant_id' => $owner->getKey(),
            'title' => 'Kites',
        ]);
        $say = fn (string $role, string $content, array $calls = []) => $conversation->messages()->create([
            'id' => (string) Str::uuid7(),
            'participant_type' => $owner->getMorphClass(),
            'participant_id' => $owner->getKey(),
            'agent' => ChatAgent::class,
            'role' => $role,
            'content' => $content,
            'attachments' => [], 'usage' => [], 'meta' => [], 'status' => MessageStatus::Completed,
            'steps' => [['content' => $content, 'tool_calls' => $calls, 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []]],
        ]);
        $say('user', 'Draw a <b>red</b> kite');
        $say('assistant', 'Here is **your kite**.<script>alert(1)</script>', [[
            'id' => 'call-1', 'name' => 'generate_image', 'arguments' => ['prompt' => 'A red kite'],
            'result' => json_encode(['url' => '/storage/kite.png', 'prompt' => 'A red kite']),
        ]]);

        $this->actingAs($this->manager());

        $this->get(ConversationResource::getUrl('view', ['record' => $conversation]))
            ->assertOk()
            ->assertSeeInOrder(['Ada', 'ada@example.com', 'data-role="user"', 'data-role="assistant"'], false)
            // What the user typed, as they typed it; the reply as the chat shows it.
            ->assertSee('Draw a <b>red</b> kite')
            ->assertSee('<strong>your kite</strong>', false)
            ->assertSee('src="/storage/kite.png"', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_a_conversation_without_messages_says_so(): void
    {
        $owner = User::factory()->create();
        $conversation = Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $owner->getMorphClass(),
            'participant_id' => $owner->getKey(),
            'title' => 'What plan am I on?',
        ]);

        $this->actingAs($this->manager());

        $this->get(ConversationResource::getUrl('view', ['record' => $conversation]))->assertOk()->assertSee('No saved messages');
    }
}
