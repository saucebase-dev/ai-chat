<?php

namespace Modules\AiChat\Providers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Ai\AiManager;
use Laravel\Ai\Models\Conversation;
use Modules\AiChat\Jobs\GenerateConversationTitle;
use Saucebase\Core\Providers\ModuleServiceProvider;

class AiChatServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $this->app->afterResolving(AiManager::class, fn () => ApplyProviderKeys::apply());
    }

    /**
     * The session list sits in the app sidebar on every signed-in page, so it
     * is shared rather than passed per page. The conversations table's
     * participant/updated_at index covers the query.
     */
    protected function shareInertiaData(): void
    {
        // The page reloads the list a few seconds after these counts, when a new title may have landed.
        Inertia::share('chat.retitle_at', GenerateConversationTitle::RETITLE_AT);

        Inertia::share('chat.sessions', function (): array {
            $user = Auth::user();

            if ($user === null) {
                return [];
            }

            return Conversation::query()
                ->where('participant_type', Conversation::participantType($user))
                ->where('participant_id', Conversation::participantKey($user))
                ->latest('updated_at')
                ->get(['id', 'title', 'updated_at'])
                ->toArray();
        });
    }
}
