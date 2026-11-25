<?php

namespace Modules\AiChat\Providers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Ai\Models\Conversation;
use Saucebase\Core\Providers\ModuleServiceProvider;

class AiChatServiceProvider extends ModuleServiceProvider
{
    /**
     * The session list sits in the chat sidebar on every chat page, so it is
     * shared rather than passed per page. The conversations table's
     * participant/updated_at index covers the query.
     */
    protected function shareInertiaData(): void
    {
        Inertia::share('chat.sessions', function (): array {
            $user = Auth::user();

            if ($user === null || ! request()->routeIs('ai-chat.*')) {
                return [];
            }

            return Conversation::query()
                ->where('participant_type', Conversation::participantType($user))
                ->where('participant_id', Conversation::participantKey($user))
                ->latest('updated_at')
                ->get(['id', 'title'])
                ->toArray();
        });
    }
}
