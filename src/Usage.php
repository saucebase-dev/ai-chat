<?php

namespace Modules\AiChat;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Modules\Billing\Contracts\BillingOwner;
use Modules\Billing\Services\BillingOwners;

/**
 * Monthly chat and image allowances, from the billing module's plan limits.
 *
 * The limit is the plan of whoever pays for the user (`BillingOwners`): the user,
 * or their workspace in an app that bills workspaces. What is used is counted per
 * user, so each member has the workspace's allowance to themselves.
 *
 * Counted from what already exists (stored messages, image files in the
 * month's folder), so there is no counter to drift. No billing module, or no
 * plan declaring the key, means unlimited.
 *
 * ponytail: counts on every request. Fine at chat scale; add a cached counter
 * if the messages query shows up as slow.
 */
class Usage
{
    public const string MESSAGES = 'ai_chat_messages';

    public const string IMAGES = 'ai_chat_images';

    /**
     * Whoever pays for this user, as billing resolves it. Null without the billing
     * module, and for a user nobody pays for (outside any workspace that does).
     */
    public static function owner(Model $user): ?BillingOwner
    {
        // class_exists: this module runs without billing.
        return $user instanceof User && class_exists(BillingOwners::class)
            ? app(BillingOwners::class)->for($user)
            : null;
    }

    /**
     * Billing reads a limit no plan mentions as zero. Here that would switch the
     * chat off for everyone the day the module is installed, so an undeclared
     * key is unlimited; once any of the owner's plans sets it, billing decides.
     * With billing and no owner there is no plan to read: nothing is allowed.
     */
    public static function limit(Model $user, string $key): ?int
    {
        if (! class_exists(BillingOwners::class)) {
            return null;
        }

        $owner = self::owner($user);

        if ($owner === null) {
            return 0;
        }

        return $owner->entitlements()->declares($key) ? $owner->planLimit($key) : null;
    }

    public static function messagesThisMonth(Model $user): int
    {
        return ConversationMessage::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))
            ->where('role', 'user')
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    public static function imagesThisMonth(Model $user): int
    {
        return count(Storage::disk('public')->files(self::imageFolder($user)));
    }

    /**
     * Where this month's images for the user are stored, so counting them is a folder listing.
     */
    public static function imageFolder(Model $user): string
    {
        return 'ai-chat/images/'.$user->getKey().'/'.now()->format('Y-m');
    }

    /**
     * Whether the user has used up a monthly allowance.
     */
    public static function reached(Model $user, string $key): bool
    {
        $limit = self::limit($user, $key);

        if ($limit === null) {
            return false;
        }

        $used = $key === self::IMAGES ? self::imagesThisMonth($user) : self::messagesThisMonth($user);

        return $used >= $limit;
    }
}
