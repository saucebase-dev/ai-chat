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
use Modules\AiChat\Ai\Tools\AboutMyAccount;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\AiChat\Usage;
use Modules\Billing\Contracts\BillingOwner;
use Modules\Billing\Enums\PlanKind;
use Modules\Billing\Models\Price;
use Modules\Billing\Models\Product;
use Modules\Billing\Models\Subscription;
use Modules\Billing\Services\BillingOwners;
use Modules\Billing\Tests\Support\TestWorkspace;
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

        // The user pays, whatever the app registered (tenancy's workspace billing): the
        // workspace tests below register their own.
        $this->app->forgetInstance(BillingOwners::class);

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

    /**
     * Subscribes the owner (a user or a workspace) to a plan with these limits.
     *
     * @param  array<string, int|null>  $limits
     */
    protected function subscribe(BillingOwner $owner, array $limits, string $name = 'Team'): void
    {
        $plan = Product::factory()->create([
            'name' => $name,
            'kind' => PlanKind::Subscription,
            'entitlements' => ['limits' => $limits],
        ]);

        Subscription::factory()->create([
            'customer_id' => $owner->billingCustomer()->create(['provider' => 'stripe'])->getKey(),
            'price_id' => Price::factory()->create(['product_id' => $plan->getKey()])->getKey(),
        ]);
    }

    /**
     * An app where the workspace pays, as with tenancy's `bill-tenants` patch: members act
     * for the workspace, anyone else for nobody.
     */
    protected function workspaceOf(User ...$members): TestWorkspace
    {
        $workspace = TestWorkspace::create([
            'name' => 'Acme',
            'billing_email' => 'billing@acme.test',
            'members' => collect($members)->mapWithKeys(fn (User $user): array => [(string) $user->id => 'member'])->all(),
        ]);

        app(BillingOwners::class)->resolveUsing(
            fn (User $user): ?TestWorkspace => ($found = TestWorkspace::find($workspace->id))?->isMember($user) ? $found : null,
        );

        return $workspace;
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

    public function test_a_members_limit_is_the_workspaces_plan(): void
    {
        $this->withoutVite();
        $member = User::factory()->create();
        $this->subscribe($this->workspaceOf($member), ['ai_chat_messages' => 3]);

        $this->assertSame(3, Usage::limit($member, Usage::MESSAGES));
        $this->actingAs($member)->get(route('ai-chat.index'))
            ->assertInertia(fn ($page) => $page->where('usage.limit', 3));
    }

    public function test_a_members_own_plan_does_not_count_when_the_workspace_pays(): void
    {
        $member = User::factory()->create();
        $this->subscribe($member, ['ai_chat_messages' => 100, 'ai_chat_images' => 100], 'Personal');
        $this->subscribe($this->workspaceOf($member), ['ai_chat_messages' => 1, 'ai_chat_images' => 2]);

        $this->assertSame(2, Usage::limit($member, Usage::IMAGES));
        $this->send($member)->assertOk();
        $this->send($member, 'One too many')->assertStatus(429)->assertJsonPath('limit', 1);
    }

    public function test_a_workspace_plan_without_the_key_leaves_its_members_unlimited(): void
    {
        $member = User::factory()->create();
        $this->subscribe($member, ['ai_chat_messages' => 1], 'Personal');
        $this->subscribe($this->workspaceOf($member), ['seats' => 3]);

        $this->assertNull(Usage::limit($member, Usage::MESSAGES));
        $this->send($member)->assertOk();
        $this->send($member)->assertOk();
    }

    public function test_each_member_has_the_workspaces_allowance_to_themselves(): void
    {
        [$first, $second] = User::factory(2)->create();
        $this->subscribe($this->workspaceOf($first, $second), ['ai_chat_messages' => 1]);

        $this->send($first)->assertOk();
        $this->send($first)->assertStatus(429);

        $this->send($second)->assertOk();
    }

    public function test_a_user_nobody_pays_for_gets_nothing(): void
    {
        Storage::fake('public');
        Image::fake();
        $outsider = User::factory()->create();
        $this->subscribe($outsider, ['ai_chat_messages' => 100, 'ai_chat_images' => 100], 'Personal');
        $this->subscribe($this->workspaceOf(User::factory()->create()), ['ai_chat_messages' => 100]);

        $this->assertSame(0, Usage::limit($outsider, Usage::MESSAGES));
        $this->assertSame(0, Usage::limit($outsider, Usage::IMAGES));
        $this->send($outsider)->assertStatus(429)->assertJsonPath('limit', 0);
        $this->assertDatabaseCount('agent_conversations', 0);

        (new GenerateImage($outsider))->handle(new Request(['prompt' => 'A red kite']));
        Image::assertNothingGenerated();
    }

    public function test_the_account_tool_reports_the_workspaces_plan(): void
    {
        [$member, $outsider] = User::factory(2)->create();
        $this->subscribe($member, ['ai_chat_messages' => 100], 'Personal');
        $this->subscribe($this->workspaceOf($member), ['ai_chat_messages' => 3]);

        $account = json_decode((string) (new AboutMyAccount($member))->handle(new Request), true);

        $this->assertSame('Team', $account['plan']['name']);
        $this->assertTrue($account['plan']['paid']);
        $this->assertSame(3, $account['plan']['limits']['limits']['ai_chat_messages']);

        $this->assertArrayNotHasKey('plan', json_decode((string) (new AboutMyAccount($outsider))->handle(new Request), true));
    }

    public function test_the_limits_are_offered_in_the_product_form(): void
    {
        $billing = Capabilities::group('billing');

        $this->assertSame('limit', $billing['ai_chat_messages']['type']);
        $this->assertSame('limit', $billing['ai_chat_images']['type']);
    }
}
