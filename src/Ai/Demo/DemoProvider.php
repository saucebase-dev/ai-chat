<?php

namespace Modules\AiChat\Ai\Demo;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Providers\Concerns;
use Laravel\Ai\Providers\Provider;

/**
 * A provider that answers from the demo files and draws its own images, so the
 * whole chat (agent, tools, storage, titles, stream) runs with no API key.
 */
class DemoProvider extends Provider implements ImageProvider, TextProvider
{
    use Concerns\GeneratesImages;
    use Concerns\GeneratesText;
    use Concerns\HasImageGateway;
    use Concerns\HasTextGateway;
    use Concerns\StreamsText;

    public function __construct(protected array $config, protected Dispatcher $events)
    {
        $this->textGateway = $this->imageGateway = new DemoGateway;
    }

    public function defaultTextModel(): string
    {
        return 'reply';
    }

    /** What the title agent asks for: it gets a title, not a demo. */
    public function cheapestTextModel(): string
    {
        return DemoGateway::TITLE;
    }

    public function smartestTextModel(): string
    {
        return 'reply';
    }

    public function defaultImageModel(): string
    {
        return 'demo';
    }

    public function defaultImageOptions(?string $size = null, ?string $quality = null): array
    {
        return [];
    }
}
