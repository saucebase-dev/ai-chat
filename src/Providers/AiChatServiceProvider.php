<?php

namespace Modules\AiChat\Providers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Ai\AiManager;
use Modules\AiChat\Jobs\GenerateConversationTitle;
use Modules\AiChat\Sessions;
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
     * is shared rather than passed per page: the newest chats and the pinned
     * ones; "Show more" (`ai-chat.sessions.more`) raises how many.
     */
    protected function shareInertiaData(): void
    {
        // The page reloads the list a few seconds after these counts, when a new title may have landed.
        Inertia::share('chat.retitle_at', GenerateConversationTitle::RETITLE_AT);

        Inertia::share('chat.sessions', function (): array {
            $user = Auth::user();

            return $user === null ? ['data' => [], 'has_more' => false] : Sessions::shared($user);
        });
    }
}
