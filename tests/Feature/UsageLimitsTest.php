<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Ai;
use Laravel\Ai\Image;
use Laravel\Ai\Tools\Request;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\Billing\Models\Product;
use Saucebase\Core\Facades\Capabilities;
use Tests\TestCase;

class UsageLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(Product::class)) {
            $this->markTestSkipped('Billing is not installed.');
        }

        config(['ai-chat.test_mode' => false]);
        Ai::fakeAgent(ChatAgent::class, array_fill(0, 5, 'Reply.'));
    }

    /**
     * Every user gets the Free plan's entitlements, so a limit on it applies to everyone.
     *
     * @param  array<string, int|null>  $limits
     */
    protected function freePlanWithLimits(array $limits): void
    {
        Product::factory()->free()->create(['entitlements' => ['limits' => $limits]]);
    }

    protected function send(User $user, string $message = 'Hello'): TestResponse
    {
        $response = $this->actingAs($user)->post(route('ai-chat.stream'), ['message' => $message]);

        if ($response->isOk()) {
            $response->streamedContent();
        }

        return $response;
    }

    public function test_the_chat_page_shows_messages_used_against_the_plan_limit(): void
    {
        $this->withoutVite();
        $this->freePlanWithLimits(['ai_chat_messages' => 50]);
        $user = User::factory()->create();
        $this->send($user)->assertOk();
        $this->send($user)->assertOk();

        $this->actingAs($user)->get(route('ai-chat.index'))->assertInertia(fn ($page) => $page
            ->where('usage.used', 2)
            ->where('usage.limit', 50)
            ->where('usage.upgrade_url', route('billing.plans'))
        );
    }

    public function test_the_chat_page_shows_no_usage_without_a_limit(): void
    {
        $this->withoutVite();
        $this->freePlanWithLimits(['seats' => 3]);

        $this->actingAs(User::factory()->create())->get(route('ai-chat.index'))
            ->assertInertia(fn ($page) => $page->where('usage', null));
    }

    public function test_without_a_limit_on_any_plan_messages_are_unlimited(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 3) as $i) {
            $this->send($user)->assertOk();
        }
    }

    public function test_a_plan_that_does_not_mention_the_key_leaves_messages_unlimited(): void
    {
        // Billing reads an unmentioned limit as zero; the chat must not switch off on install.
        $this->freePlanWithLimits(['seats' => 3]);
        $user = User::factory()->create();

        $this->send($user)->assertOk();
    }

    public function test_messages_stop_at_the_plan_limit(): void
    {
        $this->freePlanWithLimits(['ai_chat_messages' => 2]);
        $user = User::factory()->create();

        $this->send($user)->assertOk();
        $this->send($user)->assertOk();

        $this->send($user, 'One too many')
            ->assertStatus(429)
            ->assertJsonPath('limit', 2);

        $this->assertDatabaseMissing('agent_conversation_messages', ['content' => 'One too many']);
        $this->assertDatabaseCount('agent_conversations', 2);
    }

    public function test_last_months_messages_do_not_count(): void
    {
        $this->freePlanWithLimits(['ai_chat_messages' => 1]);
        $user = User::factory()->create();

        $this->travel(-1)->months();
        $this->send($user)->assertOk();
        $this->travelBack();

        $this->send($user)->assertOk();
    }

    public function test_images_stop_at_the_plan_limit(): void
    {
        Storage::fake('public');
        Image::fake();
        $this->freePlanWithLimits(['ai_chat_images' => 1]);
        $tool = new GenerateImage(User::factory()->create());

        $first = (string) $tool->handle(new Request(['prompt' => 'A red kite']));
        $second = (string) $tool->handle(new Request(['prompt' => 'A blue kite']));

        $this->assertStringContainsString('"url"', $first);
        $this->assertStringContainsString('limit of 1 image', $second);
        Image::assertNotGenerated(fn ($prompt): bool => $prompt->prompt === 'A blue kite');
    }

    public function test_the_limits_are_offered_in_the_product_form(): void
    {
        $billing = Capabilities::group('billing');

        $this->assertSame('limit', $billing['ai_chat_messages']['type']);
        $this->assertSame('limit', $billing['ai_chat_images']['type']);
    }
}
