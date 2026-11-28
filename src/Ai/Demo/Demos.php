<?php

namespace Modules\AiChat\Ai\Demo;

use Illuminate\Support\Str;
use Laravel\Ai\AiManager;

/**
 * Test mode: the demo provider answers instead of a real one, with replies read
 * from `resources/demos/{name}.json`. Each demo is offered as a model, so the
 * picker chooses what the assistant shows.
 */
class Demos
{
    public const string PROVIDER = 'demo';

    /**
     * Two conditions: the flag a developer turns on, and the environment check
     * that stops it mattering if the flag ever reaches production.
     */
    public static function enabled(): bool
    {
        return config('ai-chat.test_mode') === true && ! app()->isProduction();
    }

    /**
     * The demo provider's name, registered with laravel/ai on first use. Never
     * up front: the admin's provider list reads every configured provider.
     */
    public static function provider(): string
    {
        if (! config()->has('ai.providers.'.self::PROVIDER)) {
            config(['ai.providers.'.self::PROVIDER => ['driver' => self::PROVIDER, 'name' => self::PROVIDER, 'key' => self::PROVIDER]]);

            app(AiManager::class)->extend(self::PROVIDER, fn ($app, array $config) => new DemoProvider($config, $app['events']));
        }

        return self::PROVIDER;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(fn (string $file): string => basename($file, '.json'), glob(self::path('*')) ?: []);
    }

    /**
     * @return array{description: string, messages: list<array{role: string, parts: list<array<string, mixed>>}>, error?: string}
     */
    public static function load(string $name): array
    {
        return json_decode((string) file_get_contents(self::path($name)), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The demos as the picker's rows, `reply` first: the default.
     *
     * @return list<array{label: string, provider: string, model: string}>
     */
    public static function models(): array
    {
        $provider = self::provider();

        return collect(self::names())
            ->sortBy(fn (string $name): string => $name === 'reply' ? '' : $name)
            ->map(fn (string $name): array => ['label' => 'Demo: '.Str::headline($name), 'provider' => $provider, 'model' => $name])
            ->values()
            ->all();
    }

    protected static function path(string $name): string
    {
        return dirname(__DIR__, 3)."/resources/demos/{$name}.json";
    }
}
