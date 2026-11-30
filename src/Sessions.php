<?php

namespace Modules\AiChat;

use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Models\Conversation;

/**
 * The sidebar's chat list: every pinned chat and the newest of the rest. "Show more"
 * raises how many, for the rest of the session, so every reload of the shared list
 * (a new message, a rename, another page) returns the same list. The conversations
 * table's participant/updated_at index covers it.
 */
class Sessions
{
    public const PER_PAGE = 50;

    protected const SHOWN = 'ai-chat.sessions_shown';

    protected const COLUMNS = ['id', 'title', 'updated_at', 'pinned_at'];

    /**
     * @return array{data: list<array<string, mixed>>, has_more: bool}
     */
    public static function shared(object $user): array
    {
        $shown = self::shown();
        // One more than shown, to tell whether there are more.
        $recent = self::owned($user)->whereNull('pinned_at')->latest('updated_at')->limit($shown + 1)->get(self::COLUMNS);
        $pinned = self::owned($user)->whereNotNull('pinned_at')->latest('updated_at')->get(self::COLUMNS);

        return [
            'data' => [...$pinned->toArray(), ...$recent->take($shown)->toArray()],
            'has_more' => $recent->count() > $shown,
        ];
    }

    public const SEARCH_LIMIT = 20;

    /**
     * The user's chats whose title holds the text, newest first; `%` and `_` match themselves.
     *
     * @return list<array<string, mixed>>
     */
    public static function search(object $user, string $text): array
    {
        // `!` escapes: SQLite has no default escape character, and Postgres's LIKE is case-sensitive.
        // `!` first, so the escapes added after it aren't doubled.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($text, 'UTF-8')).'%';

        return self::owned($user)
            ->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$like])
            ->latest('updated_at')
            ->limit(self::SEARCH_LIMIT)
            ->get(self::COLUMNS)
            ->toArray();
    }

    // ponytail: grows a page per click with no ceiling; a user who opens hundreds gets them on every page.
    public static function showMore(): void
    {
        session()->put(self::SHOWN, self::shown() + self::PER_PAGE);
    }

    protected static function shown(): int
    {
        return (int) session(self::SHOWN, self::PER_PAGE);
    }

    /** @return Builder<Conversation> */
    protected static function owned(object $user): Builder
    {
        return Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user));
    }
}
