<?php

namespace Modules\AiChat\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\AiChat\Jobs\GenerateConversationTitle;
use Modules\AiChat\Settings\AiChatSettings;
use Modules\AiChat\Testing\CannedReplies;
use Modules\AiChat\Usage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AiChatController
{
    /**
     * Show a blank chat. No row exists until the first message is sent.
     */
    public function index(): Response
    {
        return Inertia::render('AiChat::Index', [
            'conversationId' => null,
            'initialMessages' => [],
            ...$this->modelProps(),
        ]);
    }

    /**
     * Show an existing conversation belonging to the authenticated user.
     */
    public function show(Request $request, string $conversation): Response
    {
        $owned = $this->ownedConversation($request, $conversation);

        return Inertia::render('AiChat::Index', [
            'conversationId' => $owned->id,
            'initialMessages' => $this->transcript($owned),
            ...$this->modelProps(),
        ]);
    }

    /**
     * The conversation as the page's UI messages: each turn's text, plus the
     * images generate_image made, so a reopened chat still shows them.
     * Ordered by id: laravel/ai keys messages with time-ordered UUIDv7.
     *
     * @return list<array{id: string, role: string, parts: list<array<string, mixed>>}>
     */
    protected function transcript(Conversation $conversation): array
    {
        return $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->orderBy('id')
            ->get(['id', 'role', 'content', 'tool_results'])
            ->map(function (ConversationMessage $message): array {
                // Cast to an array by the model; decoded here too in case a store keeps raw JSON.
                $results = $message->getAttribute('tool_results');
                $images = collect(is_array($results) ? $results : (json_decode((string) $results, true) ?: []))
                    ->filter(fn (array $result): bool => ($result['name'] ?? null) === GenerateImage::NAME && empty($result['failed']))
                    ->map(fn (array $result): array => [
                        'type' => 'tool-'.GenerateImage::NAME,
                        'toolCallId' => $result['id'],
                        'state' => 'output-available',
                        'input' => $result['arguments'] ?? [],
                        'output' => is_string($result['result']) ? $result['result'] : json_encode($result['result']),
                    ]);

                $text = trim((string) $message->getAttribute('content'));

                return [
                    'id' => (string) $message->getKey(),
                    'role' => (string) $message->getAttribute('role'),
                    'parts' => [...$images->values()->all(), ...($text === '' ? [] : [['type' => 'text', 'text' => $text]])],
                ];
            })
            // A failed reply leaves an assistant row with nothing to show.
            ->reject(fn (array $message): bool => $message['parts'] === [])
            ->values()
            ->all();
    }

    /**
     * The picker's choices. Only labels and names: providers stay on the server.
     *
     * @return array{models: list<array{label: string, model: string}>, defaultModel: ?string}
     */
    protected function modelProps(): array
    {
        $settings = app(AiChatSettings::class);

        return [
            'models' => collect($settings->available())->map(fn (array $row): array => ['label' => $row['label'], 'model' => $row['model']])->values()->all(),
            'defaultModel' => $settings->defaultModel(),
        ];
    }

    /**
     * Read one conversation as JSON, for WebMCP tools.
     */
    public function messages(Request $request, string $conversation): JsonResponse
    {
        $owned = $this->ownedConversation($request, $conversation);

        $messages = (new ChatAgent)
            ->continue($owned->id, $request->user())
            ->messages();

        return response()->json([
            'id' => $owned->id,
            'title' => $owned->getAttribute('title'),
            'messages' => collect($messages)
                ->values()
                ->map(fn (Message $message): array => [
                    'role' => $message->role->value,
                    'text' => $message->content ?? '',
                ])
                ->all(),
        ]);
    }

    /**
     * Stream an assistant reply, creating the conversation on first use.
     */
    public function stream(Request $request): SymfonyResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['nullable', 'string', 'max:36'],
            // Only what the admin offers: the browser must not pick an arbitrary (expensive) model.
            'model' => ['nullable', 'string', Rule::in(collect(app(AiChatSettings::class)->available())->pluck('model'))],
        ]);

        // Before the conversation is created, so a refused first message leaves no empty chat.
        if (Usage::reached($request->user(), Usage::MESSAGES)) {
            return response()->json([
                'message' => __('You have used all :limit messages in your plan this month.', ['limit' => Usage::limit($request->user(), Usage::MESSAGES)]),
                'limit' => Usage::limit($request->user(), Usage::MESSAGES),
            ], 429);
        }

        $conversation = isset($validated['conversation_id'])
            ? $this->ownedConversation($request, $validated['conversation_id'])
            : $this->startConversation($request, $validated['message']);

        if ($this->inTestMode()) {
            return $this->cannedStream($request, $conversation->id);
        }

        $settings = app(AiChatSettings::class);
        $offered = $settings->offered($validated['model'] ?? $settings->defaultModel());

        $response = (new ChatAgent($request->user()))
            ->continue($conversation->id, $request->user())
            ->stream($validated['message'], provider: $offered['provider'] ?? null, model: $offered['model'] ?? null)
            ->then(fn () => $this->retitle($conversation))
            ->usingVercelDataProtocol()
            ->toResponse($request);

        // A new chat moves onto its own URL, so the browser needs the id before
        // the first byte; the protocol encoder has no hook for extra frames.
        $response->headers->set('X-Conversation-Id', $conversation->id);

        return $this->keepFailuresInTheStream($response);
    }

    /**
     * Queue a better title at the user-message counts where the chat may have drifted.
     */
    protected function retitle(Conversation $conversation): void
    {
        $count = $conversation->messages()->where('role', 'user')->count();

        if (in_array($count, GenerateConversationTitle::RETITLE_AT, true)) {
            GenerateConversationTitle::dispatch($conversation->id, $count);
        }
    }

    /**
     * Two conditions: the flag a developer turns on, and the environment check
     * that stops it mattering if the flag ever reaches production.
     */
    protected function inTestMode(): bool
    {
        return config('ai-chat.test_mode') === true && ! app()->isProduction();
    }

    /**
     * Stream a canned reply, picked at random unless `?scenario=` names one.
     *
     * Both turns are stored, so history works while there is no provider. A
     * real model later reads them back as context: fine for local work, which
     * is all test mode is for.
     */
    protected function cannedStream(Request $request, string $conversationId): SymfonyResponse
    {
        $scenario = CannedReplies::pick($request->query('scenario'));
        // A fresh id per reply: the SDK merges frames that share a messageId into one message.
        $replies = new CannedReplies((string) Str::uuid());

        $conversation = Conversation::query()->findOrFail($conversationId);
        $user = $request->user();
        $this->storeTurn($conversation, $user, 'user', (string) $request->input('message'));

        $response = new StreamedResponse(function () use ($replies, $scenario, $conversation, $user): void {
            $text = '';
            $calls = [];

            foreach ($replies->frames($scenario) as $frame) {
                $this->writeFrame($frame);

                match ($frame['type']) {
                    'text-delta' => $text .= $frame['delta'],
                    'tool-input-available' => $calls[$frame['toolCallId']] = ['id' => $frame['toolCallId'], 'name' => $frame['toolName'], 'arguments' => $frame['input'], 'result' => null, 'result_id' => null],
                    'tool-output-available' => $calls[$frame['toolCallId']]['result'] = $frame['output'],
                    'tool-output-error' => $calls[$frame['toolCallId']] += ['result' => $frame['errorText'], 'failed' => true],
                    default => null,
                };

                // Slow enough to watch the reply build.
                usleep(40_000);
            }

            if ($scenario !== 'failure') {
                $this->storeTurn($conversation, $user, 'assistant', $text, array_values($calls));
            }

            $this->writeFrame('[DONE]');
        }, headers: [
            'Cache-Control' => 'no-cache, no-transform',
            'Content-Type' => 'text/event-stream',
            // As laravel/ai's own stream: nginx would otherwise deliver it in one piece.
            'X-Accel-Buffering' => 'no',
            'x-vercel-ai-ui-message-stream' => 'v1',
            'X-Conversation-Id' => $conversationId,
            'X-Chat-Test-Scenario' => $scenario,
        ]);

        return $this->keepFailuresInTheStream($response);
    }

    /**
     * Store one canned turn in the shape laravel/ai stores a real one, so the
     * chat reopens with its history while there is no provider.
     *
     * @param  list<array<string, mixed>>  $toolResults
     */
    protected function storeTurn(Conversation $conversation, mixed $user, string $role, string $content, array $toolResults = []): void
    {
        $conversation->messages()->create([
            'id' => (string) Str::uuid7(),
            'participant_type' => Conversation::participantType($user),
            'participant_id' => Conversation::participantKey($user),
            'agent' => ChatAgent::class,
            'role' => $role,
            'content' => $content,
            'attachments' => '[]',
            'tool_calls' => '[]',
            'tool_results' => json_encode($toolResults, JSON_THROW_ON_ERROR),
            'usage' => '[]',
            'meta' => '[]',
        ]);

        $conversation->touch();
    }

    /**
     * Report a mid-stream failure as a protocol frame rather than an exception.
     *
     * The encoder iterates the provider with no try/catch, so an expired key or
     * a rate limit escapes after the headers are sent, and Laravel renders an
     * HTML error page into the event stream. Caught here, the stream ends with
     * an error part the browser can show and the terminator the protocol needs.
     */
    protected function keepFailuresInTheStream(SymfonyResponse $response): SymfonyResponse
    {
        if (! $response instanceof StreamedResponse || ($stream = $response->getCallback()) === null) {
            return $response;
        }

        return $response->setCallback(function () use ($stream): void {
            $stopHiding = $this->hideProviderErrors();

            try {
                $stream();
            } catch (Throwable $e) {
                report($e);

                $this->writeFrame(['type' => 'error', 'errorText' => $this->failureMessage()]);
                $this->writeFrame('[DONE]');
            } finally {
                $stopHiding();
            }
        });
    }

    /**
     * Replace the text of any error frame on its way to the browser.
     *
     * Providers report failures as an event before raising, and the encoder
     * writes its message verbatim: organisation ids, limits, reset times. The
     * frame is kept so the browser knows the reply failed; only the wording is
     * ours. The full error still reaches the log through `report()`.
     *
     * @return Closure(): void Stops the rewriting and releases anything held back.
     */
    protected function hideProviderErrors(): Closure
    {
        $partial = '';

        // Carries the remainder so a frame split across writes is still read.
        ob_start(function (string $chunk) use (&$partial): string {
            $partial .= $chunk;
            $complete = '';

            while (($end = strpos($partial, "\n\n")) !== false) {
                $complete .= $this->withoutProviderDetail(substr($partial, 0, $end + 2));
                $partial = substr($partial, $end + 2);
            }

            return $complete;
        }, 1);

        return function () use (&$partial): void {
            ob_end_flush();

            if ($partial !== '') {
                echo $partial;
                flush();
            }
        };
    }

    /**
     * Swap the provider's wording out of one server-sent event.
     */
    protected function withoutProviderDetail(string $frame): string
    {
        if (! str_starts_with($frame, 'data: ')) {
            return $frame;
        }

        $payload = json_decode(substr($frame, 6, -2), true);

        if (! is_array($payload) || ($payload['type'] ?? null) !== 'error') {
            return $frame;
        }

        $payload['errorText'] = $this->failureMessage();

        return 'data: '.json_encode($payload, JSON_THROW_ON_ERROR)."\n\n";
    }

    protected function failureMessage(): string
    {
        return __('The assistant could not be reached. Please try again.');
    }

    /**
     * Write one server-sent event, flushing as the streamed response does.
     *
     * @param  array<string, mixed>|string  $frame
     */
    protected function writeFrame(array|string $frame): void
    {
        echo 'data: '.(is_string($frame) ? $frame : json_encode($frame, JSON_THROW_ON_ERROR))."\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }

    /**
     * Create the conversation up front so its id is known before streaming.
     */
    protected function startConversation(Request $request, string $message): Conversation
    {
        return Conversation::create([
            'id' => (string) Str::uuid(),
            'participant_type' => Conversation::participantType($request->user()),
            'participant_id' => Conversation::participantKey($request->user()),
            'title' => Str::limit(trim($message), 50, preserveWords: true) ?: __('New chat'),
        ]);
    }

    /**
     * Resolve a conversation the authenticated user owns.
     *
     * laravel/ai's continue() performs no ownership check, so every path that
     * accepts an id from the client must come through here first.
     */
    protected function ownedConversation(Request $request, string $id): Conversation
    {
        return Conversation::query()
            ->where('id', $id)
            ->where('participant_type', Conversation::participantType($request->user()))
            ->where('participant_id', Conversation::participantKey($request->user()))
            ->firstOrFail();
    }
}
