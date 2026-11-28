<?php

namespace Modules\AiChat\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Image;
use Laravel\Ai\Tools\Request;
use Modules\AiChat\Ai\Demo\Demos;
use Modules\AiChat\Settings\AiChatSettings;
use Modules\AiChat\Usage;
use Stringable;

/**
 * Generate an image from a description and store it on the public disk.
 *
 * ponytail: public disk with hashed names, so anyone with the URL can see the
 * image. Move to a private disk with signed URLs if images become sensitive.
 */
class GenerateImage implements Tool
{
    public const string NAME = 'generate_image';

    public function __construct(protected Model $user) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): Stringable|string
    {
        return 'Create an image from a detailed description. Call this when the user asks you to draw, create, generate or design an image. The image is shown to the user automatically; do not repeat its URL.';
    }

    public function handle(Request $request): Stringable|string
    {
        $prompt = trim((string) $request->string('prompt'));

        if ($prompt === '') {
            return 'No image was described, so none was generated. Ask the user what to draw.';
        }

        if (Usage::reached($this->user, Usage::IMAGES)) {
            $limit = Usage::limit($this->user, Usage::IMAGES);

            return "The user has reached their plan's limit of {$limit} image(s) this month, so none was generated. Tell them, and that upgrading their plan raises it.";
        }

        $settings = app(AiChatSettings::class);
        $config = Demos::enabled() ? ['provider' => Demos::provider()] : [
            'provider' => $settings->image_provider ?? config('ai-chat.images.provider'),
            'model' => $settings->image_model ?? config('ai-chat.images.model'),
            'quality' => $settings->image_quality ?? config('ai-chat.images.quality'),
        ];

        $path = Image::of($prompt)
            ->square()
            ->when($config['quality'] ?? null, fn ($image, string $quality) => $image->quality($quality))
            ->generate($config['provider'] ?? null, $config['model'] ?? null)
            ->storePublicly(Usage::imageFolder($this->user), 'public');

        return json_encode([
            'url' => Storage::disk('public')->url($path),
            'prompt' => $prompt,
        ], JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'prompt' => $schema->string()->description('A detailed description of the image: subject, style, colours, composition.')->required(),
        ];
    }
}
