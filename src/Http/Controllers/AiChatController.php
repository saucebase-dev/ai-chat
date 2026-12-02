<?php

namespace Modules\AiChat\Http\Controllers;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Modules\AiChat\Ai\ChatAgent;
use Modules\AiChat\Ai\Tools\GenerateImage;
use Modules\AiChat\Jobs\GenerateConversationTitle;
use Modules\AiChat\Sessions;
use Modules\AiChat\Settings\AiChatSettings;
use Modules\AiChat\Usage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AiChatController
{
    /** Messages a chat opens with, and each "older" page after that. */
    public const int MESSAGES_PER_PAGE = 50;

    /**
     * Show a blank chat. No row exists until the first message is sent.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('AiChat::Index', [
            'conversationId' => null,
            'initialMessages' => [],
            'hasOlder' => false,
            'usage' => fn () => $this->usageProps($request->user()),
            'webmcp' => fn (): bool => app(AiChatSettings::class)->webmcp_enabled,
            ...$this->modelProps(),
        ]);
    }

    /**
     * Show an existing conversation belonging to the authenticated user.
     */
    public function show(Request $request, string $conversation): Response
    {
        $owned = $this->ownedConversation($request, $conversation);

        ['messages' => $messages, 'has_older' => $hasOlder] = $this->transcript($owned);

        return Inertia::render('AiChat::Index', [
            'conversationId' => $owned->id,
            'initialMessages' => $messages,
            'hasOlder' => $hasOlder,
            'usage' => fn () => $this->usageProps($request->user()),
            'webmcp' => fn (): bool => app(AiChatSettings::class)->webmcp_enabled,
            ...$this->modelProps(),
        ]);
    }

    /**
     * The messages before another one, for the page's "older" loads as the reader scrolls up.
     */
    public function history(Request $request, string $conversation): JsonResponse
    {
        $owned = $this->ownedConversation($request, $conversation);
        $validated = $request->validate(['before' => ['nullable', 'string', 'max:36']]);

        return response()->json($this->transcript($owned, $validated['before'] ?? null));
    }

    /**
     * A page of the conversation as the page's UI messages, oldest first: each turn's
     * text, plus the images generate_image made, so a reopened chat still shows them.
     * The newest page, or the one before the message `$before`. Ordered by id:
     * laravel/ai keys messages with time-ordered UUIDv7.
     *
     * @return array{messages: list<array{id: string, role: string, parts: list<array<string, mixed>>}>, has_older: bool}
     */
    protected function transcript(Conversation $conversation, ?string $before = null): array
    {
        // One more than a page, to tell whether there are older ones.
        $rows = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->when($before, fn ($query) => $query->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit(self::MESSAGES_PER_PAGE + 1)
            ->get(['id', 'role', 'content', 'steps']);

        $messages = $rows->take(self::MESSAGES_PER_PAGE)->reverse()
            ->map(function (ConversationMessage $message): array {
                $images = collect($message->tool_results)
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
            // A failed reply leaves an assistant row with nothing to show. The next page
            // starts before the first message shown, so it skips nothing.
            ->reject(fn (array $message): bool => $message['parts'] === [])
            ->values()
            ->all();

        return ['messages' => $messages, 'has_older' => $rows->count() > self::MESSAGES_PER_PAGE];
    }

    /**
     * This month's messages against the plan's limit, for the counter under the box.
     * None without a limit; the upgrade link only when billing is installed.
     *
     * @return array{used: int, limit: int, upgrade_url: ?string}|null
     */
    protected function usageProps(Model $user): ?array
    {
        $limit = Usage::limit($user, Usage::MESSAGES);

        return $limit === null ? null : [
            'used' => Usage::messagesThisMonth($user),
            'limit' => $limit,
            'upgrade_url' => Route::has('billing.plans') ? route('billing.plans') : null,
        ];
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
            // Ask again: the new answer replaces the last turn instead of adding one.
            'regenerate' => ['boolean'],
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

        $settings = app(AiChatSettings::class);
        $offered = $settings->offered($validated['model'] ?? $settings->defaultModel());
        $replaced = $request->boolean('regenerate') && isset($validated['conversation_id']) ? $this->lastTurn($conversation, $validated['message']) : [];

        $response = (new ChatAgent($request->user()))
            ->continue($conversation->id, $request->user())
            ->stream($validated['message'], provider: $offered['provider'] ?? null, model: $offered['model'] ?? null)
            // After laravel/ai stores the new turn, so a failed retry keeps the old answer.
            ->then(function () use ($conversation, $replaced): void {
                $conversation->messages()->whereKey($replaced)->delete();
                $this->retitle($conversation);
            })
            ->catch(fn () => $this->forgetFailedTurn($conversation))
            ->usingVercelDataProtocol()
            ->toResponse($request);

        // A new chat moves onto its own URL, so the browser needs the id before
        // the first byte; the protocol encoder has no hook for extra frames.
        $response->headers->set('X-Conversation-Id', $conversation->id);

        return $this->keepFailuresInTheStream($response);
    }

    /**
     * Ids of the latest turn: its user message and everything after it. None
     * when that message isn't the one asked again: a failed reply stores
     * nothing, so retrying it must leave the turn before it alone.
     *
     * @return list<string>
     */
    protected function lastTurn(Conversation $conversation, string $message): array
    {
        $last = $conversation->messages()->where('role', 'user')->orderByDesc('id')->first(['id', 'content']);

        if ($last === null || trim((string) $last->getAttribute('content')) !== trim($message)) {
            return [];
        }

        return $conversation->messages()->where('id', '>=', $last->getKey())->pluck('id')->all();
    }

    /**
     * Drop the turn laravel/ai stores when a reply fails after its first step: a
     * failed reply stores nothing, so it doesn't count against the user's monthly
     * messages and trying again doesn't repeat the question.
     */
    protected function forgetFailedTurn(Conversation $conversation): void
    {
        $failed = $conversation->messages()->where('role', 'assistant')->where('status', MessageStatus::Failed)->max('id');

        if ($failed === null) {
            return;
        }

        $question = $conversation->messages()->where('role', 'user')->where('id', '<', $failed)->max('id');

        $conversation->messages()->whereKey(array_filter([$question, $failed]))->delete();
    }

    /**
     * The user's chats matching the search box, by title.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => Sessions::search($request->user(), $validated['q'])]);
    }

    /**
     * Show the next page of older chats in the sidebar, from now on in this session.
     */
    public function more(): RedirectResponse
    {
        Sessions::showMore();

        return back();
    }

    /**
     * Rename or pin a chat. Not activity: the list keeps its order.
     */
    public function update(Request $request, string $conversation): RedirectResponse
    {
        $owned = $this->ownedConversation($request, $conversation);
        $validated = $request->validate([
            'title' => ['required_without:pinned', 'string', 'max:100'],
            'pinned' => ['sometimes', 'boolean'],
        ]);

        $owned->timestamps = false;
        $owned->update([
            ...isset($validated['title']) ? ['title' => $validated['title'], 'renamed_at' => now()] : [],
            ...isset($validated['pinned']) ? ['pinned_at' => $validated['pinned'] ? now() : null] : [],
        ]);

        return back();
    }

    /**
     * Delete a chat and its messages.
     */
    public function destroy(Request $request, string $conversation): RedirectResponse
    {
        $owned = $this->ownedConversation($request, $conversation);

        $owned->messages()->delete();
        $owned->delete();

        // Stay on the chat that's open, unless it was the one deleted.
        $previous = url()->previous();
        $stay = str_starts_with($previous, route('ai-chat.index')) && $previous !== route('ai-chat.show', $owned->id);

        return $stay ? back() : to_route('ai-chat.index');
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
            // Stop aborts the request, and PHP would end at its next write before
            // laravel/ai stores the turn. Finishing keeps the reply.
            // ponytail: the model keeps generating after Stop; store the partial text if that cost matters.
            ignore_user_abort(true);
            // A long answer, or one with tool calls, can take minutes; PHP's default 30 seconds ends it mid-stream.
            set_time_limit(300);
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
