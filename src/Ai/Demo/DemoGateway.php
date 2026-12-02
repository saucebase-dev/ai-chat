<?php

namespace Modules\AiChat\Ai\Demo;

use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Gateway\ImageGateway;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\Citation as CitationData;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\GeneratedImage;
use Laravel\Ai\Responses\Data\ImageUsage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\UrlCitation;
use Laravel\Ai\Responses\ImageResponse;
use Laravel\Ai\Streaming\Events\Citation;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;

use function Laravel\Ai\ulid;

/**
 * Plays a demo's reply one model step at a time. A reply's parts split after
 * each run of tool calls: the step ends there, laravel/ai runs the real tools,
 * and the next step picks up after them.
 */
class DemoGateway implements ImageGateway, StepTextGateway
{
    /** The model name the title agent gets. */
    public const string TITLE = 'title';

    public function generateTextStep(
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        ?int $timeout,
        StepContext $stepContext,
    ): StepResponse {
        $stream = $this->generateStreamStep('', $provider, $model, $instructions, $messages, $tools, $schema, $options, $timeout, $stepContext);

        foreach ($stream as $event) {
            // Drained: only the step's result matters here.
        }

        return $stream->getReturn();
    }

    public function generateStreamStep(
        string $invocationId,
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        ?int $timeout,
        StepContext $stepContext,
    ): Generator {
        yield (new StreamStart(ulid(), $provider->name(), $model, time()))->withInvocationId($invocationId);

        if ($model === self::TITLE) {
            // The transcript opens with the user's first message: "User: …".
            $title = Str::of(strtok($this->lastPrompt($messages), "\n") ?: '')->after(':')->squish()->words(6, '')->toString();

            return $this->response($provider, $model, $title ?: 'Demo chat');
        }

        $demo = Demos::load(in_array($model, Demos::names(), true) ? $model : 'reply');
        $steps = $this->steps(collect($demo['messages'])->last(fn (array $message): bool => $message['role'] === 'assistant')['parts']);
        $index = min($this->stepsTaken($messages), count($steps) - 1);
        $messageId = ulid();
        $text = '';
        $calls = [];
        $citations = [];

        foreach ($steps[$index] as $part) {
            $type = $part['type'];

            if ($type === 'text' || $type === 'reasoning') {
                $id = ulid();

                yield ($type === 'text' ? new TextStart(ulid(), $messageId, time()) : new ReasoningStart(ulid(), $id, time()))->withInvocationId($invocationId);

                foreach (preg_split('/(?<= )/', $part['text'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
                    $this->pause();

                    yield ($type === 'text' ? new TextDelta(ulid(), $messageId, $piece, time()) : new ReasoningDelta(ulid(), $id, $piece, time()))->withInvocationId($invocationId);
                }

                yield ($type === 'text' ? new TextEnd(ulid(), $messageId, time()) : new ReasoningEnd(ulid(), $id, time()))->withInvocationId($invocationId);

                $text .= $type === 'text' ? $part['text'] : '';
            } elseif ($type === 'source-url') {
                $citation = new UrlCitation($part['url'], $part['title'] ?? null);
                $citations[] = $citation;

                yield (new Citation(ulid(), $messageId, $citation, time()))->withInvocationId($invocationId);
            } elseif (str_starts_with($type, 'tool-')) {
                $call = new ToolCall($part['toolCallId'].'-'.ulid(), substr($type, 5), $part['input'] ?? []);
                $calls[] = $call;

                yield (new ToolCallEvent(ulid(), $call, time()))->withInvocationId($invocationId);
            }
        }

        // The provider gives out at the end of the reply: the loop throws, the controller reports it.
        if (isset($demo['error']) && $index === count($steps) - 1) {
            yield (new Error(ulid(), 'demo_failure', $demo['error'], false, time()))->withInvocationId($invocationId);

            return null;
        }

        return $this->response($provider, $model, $text, $calls, $citations);
    }

    public function generateImage(
        ImageProvider $provider,
        string $model,
        string $prompt,
        array $attachments = [],
        ?string $size = null,
        ?string $quality = null,
        ?int $timeout = null,
        array $providerOptions = [],
    ): ImageResponse {
        return new ImageResponse(
            new Collection([new GeneratedImage(base64_encode($this->drawing($prompt)), 'image/png')]),
            new ImageUsage,
            new Meta($provider->name(), $model),
        );
    }

    /**
     * A reply's parts as steps: each ends after a run of tool calls.
     *
     * @param  list<array<string, mixed>>  $parts
     * @return list<list<array<string, mixed>>>
     */
    protected function steps(array $parts): array
    {
        $steps = [[]];

        foreach ($parts as $i => $part) {
            $steps[array_key_last($steps)][] = $part;

            $isTool = str_starts_with($part['type'], 'tool-');
            $nextIsTool = str_starts_with($parts[$i + 1]['type'] ?? 'tool-', 'tool-');

            if ($isTool && ! $nextIsTool) {
                $steps[] = [];
            }
        }

        return $steps;
    }

    /**
     * How many steps of this reply have run: the tool results since the user's message.
     *
     * @param  array<int, mixed>  $messages
     */
    protected function stepsTaken(array $messages): int
    {
        $taken = 0;

        foreach (array_reverse($messages) as $message) {
            if ($message instanceof UserMessage) {
                break;
            }

            $taken += $message instanceof ToolResultMessage ? 1 : 0;
        }

        return $taken;
    }

    /**
     * @param  array<int, mixed>  $messages
     */
    protected function lastPrompt(array $messages): string
    {
        $message = collect($messages)->last(fn ($message): bool => $message instanceof UserMessage);

        return $message instanceof UserMessage ? $message->content : '';
    }

    /**
     * @param  list<ToolCall>  $calls
     * @param  list<CitationData>  $citations
     */
    protected function response(TextProvider $provider, string $model, string $text, array $calls = [], array $citations = []): StepResponse
    {
        return new StepResponse(
            $text,
            $calls,
            $calls === [] ? FinishReason::Stop : FinishReason::ToolCalls,
            new TextUsage,
            new Meta($provider->name(), $model, new Collection($citations)),
        );
    }

    /**
     * About a real model's pace (~80 words a second); instant under tests.
     */
    protected function pause(): void
    {
        if (! app()->runningUnitTests()) {
            usleep(12_000);
        }
    }

    /**
     * A sun over the sea, its colours picked from the prompt: the same prompt, the same picture.
     */
    protected function drawing(string $prompt): string
    {
        $hue = crc32($prompt) % 360;
        [$sky, $sun, $sea] = [$this->hsl($hue, 45, 22), $this->hsl(($hue + 40) % 360, 90, 65), $this->hsl(($hue + 180) % 360, 55, 30)];

        $image = imagecreatetruecolor(512, 512);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$sky));
        imagefilledellipse($image, 256, 210, 180, 180, imagecolorallocate($image, ...$sun));
        imagefilledrectangle($image, 0, 330, 511, 511, imagecolorallocate($image, ...$sea));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * @return array{int, int, int}
     */
    protected function hsl(int $h, int $s, int $l): array
    {
        $s /= 100;
        $l /= 100;
        $k = fn (int $n): float => fmod($n + $h / 30, 12);
        $a = $s * min($l, 1 - $l);
        $f = fn (int $n): int => (int) round(255 * ($l - $a * max(-1, min($k($n) - 3, 9 - $k($n), 1))));

        return [$f(0), $f(8), $f(4)];
    }
}
