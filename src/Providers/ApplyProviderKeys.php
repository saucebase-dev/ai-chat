<?php

namespace Modules\AiChat\Providers;

use Modules\AiChat\Settings\AiChatSettings;
use Throwable;

/**
 * Copy the API keys saved in the admin into laravel/ai's config.
 *
 * Runs when laravel/ai is first resolved in a request, so the keys are read
 * only when the app talks to a provider. A long-running worker keeps the keys
 * it started with: restart it after changing them.
 */
class ApplyProviderKeys
{
    public static function apply(): void
    {
        try {
            $keys = app(AiChatSettings::class)->api_keys;
        } catch (Throwable) {
            // Settings not migrated yet (install, a fresh test database): config keys stand.
            return;
        }

        foreach (array_filter($keys) as $provider => $key) {
            config(["ai.providers.{$provider}.key" => $key]);
        }
    }
}
