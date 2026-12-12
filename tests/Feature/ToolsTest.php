<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Image;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Tools\Request;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Ai\Tools\AboutMyAccount;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\Billing\Services\BillingOwners;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Test mode sends images to the demo provider; these tests are about the real one.
        config(['ai-chat.test_mode' => false]);
    }

    public function test_the_agent_offers_web_search_the_account_and_images(): void
    {
        $tools = collect((new ChatAgent(User::factory()->create()))->tools());

        $this->assertTrue($tools->contains(fn ($tool) => $tool instanceof WebSearch));
        $this->assertTrue($tools->contains(fn ($tool) => $tool instanceof AboutMyAccount));
        $this->assertTrue($tools->contains(fn ($tool) => $tool instanceof GenerateImage));
    }

    public function test_without_a_user_only_web_search_is_offered(): void
    {
        $tools = collect((new ChatAgent)->tools());

        $this->assertCount(1, $tools);
        $this->assertInstanceOf(WebSearch::class, $tools->first());
    }

    public function test_the_account_tool_describes_the_signed_in_user(): void
    {
        $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
        User::factory()->create(['name' => 'Someone Else']);

        $account = json_decode((string) (new AboutMyAccount($user))->handle(new Request), true);

        $this->assertSame('Ada Lovelace', $account['name']);
        $this->assertSame('ada@example.com', $account['email']);
        $this->assertArrayHasKey('member_since', $account);
        $this->assertStringNotContainsString('Someone Else', json_encode($account));
    }

    public function test_the_account_tool_includes_the_plan_when_billing_is_installed(): void
    {
        $user = User::factory()->create();

        if (! method_exists($user, 'planName')) {
            $this->markTestSkipped('Billing is not installed.');
        }

        // The user pays, whatever the app registered (tenancy's workspace billing).
        $this->app->forgetInstance(BillingOwners::class);

        $account = json_decode((string) (new AboutMyAccount($user))->handle(new Request), true);

        $this->assertArrayHasKey('plan', $account);
        $this->assertArrayHasKey('paid', $account['plan']);
    }

    public function test_the_image_tool_generates_and_stores_an_image(): void
    {
        Storage::fake('public');
        Image::fake();

        $result = json_decode((string) (new GenerateImage(User::factory()->create()))->handle(new Request(['prompt' => 'A lighthouse at dusk'])), true);

        $this->assertSame('A lighthouse at dusk', $result['prompt']);
        $this->assertStringContainsString('/storage/ai-chat/images/', $result['url']);
        $this->assertCount(1, Storage::disk('public')->allFiles('ai-chat/images'));

        Image::assertGenerated(fn ($prompt): bool => $prompt->prompt === 'A lighthouse at dusk');
    }

    public function test_the_image_provider_model_and_quality_come_from_config(): void
    {
        Storage::fake('public');
        Image::fake();
        config(['ai-chat.images' => ['provider' => 'openai', 'model' => 'gpt-image-2', 'quality' => 'low']]);

        (new GenerateImage(User::factory()->create()))->handle(new Request(['prompt' => 'A red kite']));

        Image::assertGenerated(fn ($prompt): bool => $prompt->model === 'gpt-image-2'
            && $prompt->quality === 'low'
            && $prompt->provider->name() === 'openai');
    }

    public function test_the_image_tool_needs_a_prompt(): void
    {
        Image::fake();

        $result = (string) (new GenerateImage(User::factory()->create()))->handle(new Request(['prompt' => '  ']));

        $this->assertStringContainsString('No image was described', $result);
        Image::assertNothingGenerated();
    }
}
