<?php

namespace Modules\AiChat\Ai;

use Laravel\Ai\AiManager;
use Throwable;

/**
 * The providers in config/ai.php, by what laravel/ai can do with them.
 *
 * Asked of laravel/ai rather than listed here: a provider it can't build a
 * text (or image) client for can't answer the chat (or draw), whatever its
 * config says. Cohere, Jina and Voyage AI are embeddings and reranking;
 * ElevenLabs is audio.
 */
class Providers
{
    /** How each provider writes its own name. Others are headlined from their key. */
    public const array LABELS = [
        'anthropic' => 'Anthropic',
        'azure' => 'Azure OpenAI',
        'bedrock' => 'Amazon Bedrock',
        'cohere' => 'Cohere',
        'deepseek' => 'DeepSeek',
        'eleven' => 'ElevenLabs',
        'gemini' => 'Gemini',
        'groq' => 'Groq',
        'jina' => 'Jina',
        'mistral' => 'Mistral',
        'ollama' => 'Ollama',
        'openai' => 'OpenAI',
        'openai-compatible' => 'OpenAI-compatible',
        'openrouter' => 'OpenRouter',
        'voyageai' => 'Voyage AI',
        'xai' => 'xAI',
    ];

    public static function label(string $provider): string
    {
        return self::LABELS[$provider] ?? str($provider)->headline()->toString();
    }

    /**
     * Providers that can answer the chat, name => label.
     *
     * @return array<string, string>
     */
    public static function text(): array
    {
        return self::capable(fn (AiManager $ai, string $name) => $ai->textProvider($name));
    }

    /**
     * Providers that can generate images, name => label.
     *
     * @return array<string, string>
     */
    public static function images(): array
    {
        return self::capable(fn (AiManager $ai, string $name) => $ai->imageProvider($name));
    }

    /**
     * @return array<string, string>
     */
    protected static function capable(callable $resolve): array
    {
        $ai = app(AiManager::class);

        return collect(array_keys(config('ai.providers', [])))
            ->filter(function (string $name) use ($ai, $resolve): bool {
                try {
                    $resolve($ai, $name);

                    return true;
                } catch (Throwable) {
                    return false;
                }
            })
            ->mapWithKeys(fn (string $name): array => [$name => self::label($name)])
            ->all();
    }
}
