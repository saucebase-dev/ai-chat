<?php

namespace Modules\AiChat\Settings;

use Modules\AiChat\Ai\Demo\Demos;
use Spatie\LaravelSettings\Settings;

class AiChatSettings extends Settings
{
    /** Added to the assistant's own instructions: tone, scope, what the product is. */
    public string $instructions;

    /**
     * The models users may pick, as rows of `label`, `provider` (nullable) and
     * `model`. Empty: no picker, the provider's default model. No var tag:
     * spatie/laravel-settings reads it for casts and cannot resolve a row shape.
     */
    public array $models;

    /** The `model` of the row picked when the user hasn't chosen one. */
    public ?string $default_model;

    /**
     * API keys by provider (`openai`, `anthropic`…), encrypted at rest. A key
     * here wins over the provider's key in config/.env. No var tag: see above.
     */
    public array $api_keys;

    /** Where generate_image goes. Null: `ai-chat.images` config, then laravel/ai's default. */
    public ?string $image_provider;

    public ?string $image_model;

    /** low, medium or high. */
    public ?string $image_quality;

    /** WebMCP (beta): the chat offers the visitor's own browser agent its tools. */
    public bool $webmcp_enabled;

    public static function group(): string
    {
        return 'ai_chat';
    }

    public static function encrypted(): array
    {
        return ['api_keys'];
    }

    /**
     * Whether a provider can be called: a key here, or one in its config.
     */
    public function hasKey(?string $provider): bool
    {
        $provider ??= config('ai.default');

        return filled($this->api_keys[$provider] ?? null) || filled(config("ai.providers.{$provider}.key"));
    }

    /**
     * The offered models whose provider has a key: what users may pick. In
     * test mode, the demos instead: nothing reaches a paid provider.
     *
     * @return list<array<string, mixed>>
     */
    public function available(): array
    {
        if (Demos::enabled()) {
            return Demos::models();
        }

        return collect($this->models)->filter(fn (array $row): bool => $this->hasKey($row['provider'] ?? null))->values()->all();
    }

    /**
     * The model a chat starts on: the admin's default while its provider has a
     * key, else the first offered model; null leaves laravel/ai's default.
     */
    public function defaultModel(): ?string
    {
        $available = collect($this->available())->pluck('model');

        return $available->contains($this->default_model) ? $this->default_model : $available->first();
    }

    /**
     * The offered row for a model name, or null when it isn't offered.
     *
     * @return array{label: string, provider: ?string, model: string}|null
     */
    public function offered(?string $model): ?array
    {
        return collect($this->available())->firstWhere('model', $model);
    }
}
