<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Ai;
use Laravel\Ai\Tools\Request;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Ai\Tools\AboutMyAccount;
use Modules\AiChat\Usage;
use Modules\Billing\Services\BillingOwners;
use Tests\TestCase;

/**
 * An app without the billing module has no plans, so nothing is limited. The rest of the
 * limits, which need billing, are in `UsageLimitsTest`.
 */
class UsageWithoutBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (class_exists(BillingOwners::class)) {
            $this->markTestSkipped('Billing is installed.');
        }

        config(['ai-chat.test_mode' => false]);
        Ai::fakeAgent(ChatAgent::class, array_fill(0, 5, 'Reply.'));
    }

    public function test_nothing_is_limited(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();

        $this->assertNull(Usage::limit($user, Usage::MESSAGES));
        $this->assertNull(Usage::limit($user, Usage::IMAGES));
        $this->assertFalse(Usage::reached($user, Usage::MESSAGES));
        $this->assertFalse(Usage::reached($user, Usage::IMAGES));

        $this->actingAs($user)->post(route('ai-chat.stream'), ['message' => 'Hello'])->assertOk()->streamedContent();
        $this->actingAs($user)->get(route('ai-chat.index'))->assertInertia(fn ($page) => $page->where('usage', null));
    }

    public function test_the_account_tool_reports_no_plan(): void
    {
        $account = json_decode((string) (new AboutMyAccount(User::factory()->create()))->handle(new Request), true);

        $this->assertArrayNotHasKey('plan', $account);
    }
}
