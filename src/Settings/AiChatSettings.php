<?php

namespace Modules\AiChat\Settings;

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

    public static function group(): string
    {
        return 'ai_chat';
    }

    /**
     * The offered row for a model name, or null when it isn't offered.
     *
     * @return array{label: string, provider: ?string, model: string}|null
     */
    public function offered(?string $model): ?array
    {
        return collect($this->models)->firstWhere('model', $model);
    }
}
