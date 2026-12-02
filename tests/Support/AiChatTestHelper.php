<?php

namespace Modules\AiChat\Tests\Support;

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Settings\AiChatSettings;
use Modules\AiChat\Usage;
use Modules\Billing\Enums\PlanKind;
use Modules\Billing\Models\Price;
use Modules\Billing\Models\Product;
use Modules\Billing\Models\Subscription;

/**
 * Data for the E2E specs, called through laravel-playwright's `callFunction`. Each spec signs
 * in a user of its own (the `credentials` fixture), so what is made here is theirs alone.
 */
class AiChatTestHelper
{
    /**
     * A chat of the user's with `$messages` messages, "Message 1" (a question) to "Message N",
     * alternating question and reply. Returns its id.
     */
    public static function conversation(string $email, string $title = 'Chat', int $messages = 0): string
    {
        $user = User::where('email', $email)->firstOrFail();

        $conversation = Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->getKey(),
            'title' => $title,
        ]);

        for ($n = 1; $n <= $messages; $n++) {
            $conversation->messages()->create([
                // A millisecond apart: ids made in the same millisecond have no set order.
                'id' => (string) Str::uuid7(now()->subMinute()->addMilliseconds($n)),
                'participant_type' => $user->getMorphClass(),
                'participant_id' => $user->getKey(),
                'agent' => ChatAgent::class,
                'role' => $n % 2 ? 'user' : 'assistant',
                // Cast to JSON by the model: arrays, not JSON strings, or the stored history won't load.
                'content' => "Message {$n} ".str_repeat('words ', $n % 7 * 10),
                'attachments' => [],
                'steps' => [],
                'usage' => [],
                'meta' => [],
                'status' => MessageStatus::Completed,
            ]);
        }

        return $conversation->id;
    }

    /**
     * `$count` chats of the user's, "Chat 1" the newest. Returns their ids, newest first.
     *
     * @return list<string>
     */
    public static function conversations(string $email, int $count): array
    {
        $user = User::where('email', $email)->firstOrFail();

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

    /**
     * Subscribes the user to a plan with a monthly message limit: theirs alone, so specs
     * running beside it keep no limit (a key none of a user's plans declares is unlimited).
     * Returns the limit the user ends up with: an app's free plan can allow more (the chat
     * template's allows 50), and billing gives the user the more generous of the two. Null
     * without billing.
     */
    public static function limitMessages(string $email, int $limit): ?int
    {
        if (! class_exists(Product::class)) {
            return null;
        }

        $user = User::where('email', $email)->firstOrFail();
        $plan = Product::factory()->create([
            'kind' => PlanKind::Subscription,
            'entitlements' => ['limits' => [Usage::MESSAGES => $limit]],
        ]);
        $price = Price::factory()->create(['product_id' => $plan->getKey()]);
        $customer = $user->billingCustomer()->create([
            'email' => $user->email,
            'name' => $user->name,
            'provider' => 'stripe',
            'provider_customer_id' => 'cus_e2e_'.Str::random(12),
        ]);
        Subscription::factory()->create([
            'customer_id' => $customer->getKey(),
            'price_id' => $price->getKey(),
        ]);

        return Usage::limit($user->fresh(), Usage::MESSAGES);
    }

    /** Turns WebMCP (beta) on or off for the whole site. Returns what it was. */
    public static function webMcp(bool $enabled): bool
    {
        $settings = app(AiChatSettings::class);
        $was = $settings->webmcp_enabled;
        $settings->webmcp_enabled = $enabled;
        $settings->save();

        return $was;
    }
}
