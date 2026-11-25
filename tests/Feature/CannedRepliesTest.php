<?php

namespace Modules\AiChat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AiChat\Testing\CannedReplies;
use Tests\TestCase;

class CannedRepliesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Collect one scenario's frames.
     *
     * @return list<array<string, mixed>>
     */
    protected function framesFor(string $scenario): array
    {
        return iterator_to_array((new CannedReplies('mock-1'))->frames($scenario), false);
    }

    /**
     * Every frame type the installed package can actually emit.
     *
     * Read out of the event classes rather than restated here: the whole risk
     * with canned frames is that the package renames a type and they go on
     * describing a protocol nobody speaks any more.
     *
     * @return list<string>
     */
    protected function protocolTypes(): array
    {
        $types = [];

        foreach (glob(base_path('vendor/laravel/ai/src/Streaming/Events/*.php')) ?: [] as $file) {
            preg_match_all("/'type' => '([a-z-]+)'/", (string) file_get_contents($file), $matches);
            $types = array_merge($types, $matches[1]);
        }

        return array_values(array_unique($types));
    }

    public function test_every_scenario_speaks_the_protocol_the_package_emits(): void
    {
        $known = $this->protocolTypes();

        $this->assertContains('tool-input-available', $known, 'the vendor scan found nothing, so this test proves nothing');

        foreach (array_keys(CannedReplies::SCENARIOS) as $scenario) {
            foreach ($this->framesFor($scenario) as $frame) {
                $this->assertContains(
                    $frame['type'],
                    $known,
                    "Scenario [{$scenario}] emits [{$frame['type']}], which Laravel\\Ai no longer sends.",
                );
            }
        }
    }

    public function test_every_scenario_opens_with_a_start_frame(): void
    {
        foreach (array_keys(CannedReplies::SCENARIOS) as $scenario) {
            $this->assertSame('start', $this->framesFor($scenario)[0]['type'], $scenario);
        }
    }

    public function test_only_the_failure_scenario_ends_without_finishing(): void
    {
        foreach (array_keys(CannedReplies::SCENARIOS) as $scenario) {
            $frames = $this->framesFor($scenario);
            $last = end($frames)['type'];

            $scenario === 'failure'
                ? $this->assertSame('error', $last)
                : $this->assertSame('finish', $last, $scenario);
        }
    }

    public function test_a_named_scenario_is_honoured_and_anything_else_is_random(): void
    {
        $this->assertSame('markdown', CannedReplies::pick('markdown'));
        $this->assertArrayHasKey(CannedReplies::pick('nonsense'), CannedReplies::SCENARIOS);
        $this->assertArrayHasKey(CannedReplies::pick(null), CannedReplies::SCENARIOS);
    }

    public function test_it_streams_canned_frames_instead_of_calling_the_model(): void
    {
        config(['ai-chat.test_mode' => true]);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hello?']);

        $response->assertOk();
        $response->assertHeader('x-vercel-ai-ui-message-stream', 'v1');

        $response->assertHeader('X-Accel-Buffering', 'no');

        $scenario = $response->headers->get('X-Chat-Test-Scenario');
        $this->assertArrayHasKey($scenario, CannedReplies::SCENARIOS);

        $body = $response->streamedContent();
        $this->assertStringContainsString('data: {"type":"start"', $body);
        $this->assertStringContainsString("data: [DONE]\n\n", $body);
    }

    public function test_each_canned_reply_is_a_new_message(): void
    {
        config(['ai-chat.test_mode' => true]);
        $user = User::factory()->create();

        $first = $this->actingAs($user)->post(route('ai-chat.stream').'?scenario=reply', ['message' => 'One']);
        $conversationId = $first->headers->get('X-Conversation-Id');
        $second = $this->actingAs($user)->post(route('ai-chat.stream').'?scenario=reply', ['message' => 'Two', 'conversation_id' => $conversationId]);

        // The SDK treats a repeated messageId as the same message, so a second reply would overwrite the first.
        $startOf = fn (string $body): string => json_decode(substr(explode("\n", $body)[0], 6), true)['messageId'];

        $this->assertNotSame($startOf($first->streamedContent()), $startOf($second->streamedContent()));
    }

    public function test_the_failure_scenario_never_leaks_the_provider_wording(): void
    {
        config(['ai-chat.test_mode' => true]);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream').'?scenario=failure', ['message' => 'Hello?']);

        $body = $response->streamedContent();

        $this->assertStringNotContainsString('org-EXAMPLE0000', $body);
        $this->assertStringNotContainsString('Rate limit reached', $body);
        $this->assertStringContainsString('The assistant could not be reached', $body);
    }

    public function test_test_mode_is_refused_in_production(): void
    {
        config(['ai-chat.test_mode' => true]);
        $this->app['env'] = 'production';

        $this->assertTrue($this->app->isProduction());

        // Reaching the real agent is the proof it did not take the canned path;
        // with no provider configured for tests that surfaces as a failure
        // frame rather than a scenario header.
        $response = $this->actingAs(User::factory()->create())
            ->post(route('ai-chat.stream'), ['message' => 'Hello?']);

        $this->assertNull($response->headers->get('X-Chat-Test-Scenario'));
    }
}
