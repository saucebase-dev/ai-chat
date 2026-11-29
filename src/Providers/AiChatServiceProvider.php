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
     * The session list: the newest chats and the pinned ones; "Show more"
     * (`ai-chat.sessions.more`) raises how many. Shared, as the app sidebar shows it
     * on every page when `ai-chat.sessions` is `sidebar`; with `page` only the chat
     * pages need it, and the rest skip the query.
     */
    protected function shareInertiaData(): void
    {
        // The page reloads the list a few seconds after these counts, when a new title may have landed.
        Inertia::share('chat.retitle_at', GenerateConversationTitle::RETITLE_AT);

        Inertia::share('chat.sessions_in', fn (): string => config('ai-chat.sessions'));

        Inertia::share('chat.sessions', function (): array {
            $user = Auth::user();
            $needed = config('ai-chat.sessions') === 'sidebar' || request()->routeIs('ai-chat.*');

            return $user === null || ! $needed ? ['data' => [], 'has_more' => false] : Sessions::shared($user);
        });
    }
}
