import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Sidebar,
    SidebarContent,
    SidebarProvider,
} from '@/components/ui/sidebar';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/utils';
import { Chat, useChat } from '@ai-sdk/react';
import { router, usePage } from '@inertiajs/react';
import { useT } from '@saucebase/react/i18n';
import { DefaultChatTransport, type UIMessage } from 'ai';
import { useCallback, useEffect, useRef, useState } from 'react';
import IconHistory from '~icons/heroicons/clock';
import IconSparkles from '~icons/heroicons/sparkles';
import { chatTools } from '../../lib/chatTools';
import { csrfToken } from '../../lib/http';
import type { SessionList } from '../../lib/sessions';
import type { Usage } from '../../lib/usage';
import { registerWebMcpTools } from '../../lib/webmcp';
import '../chat.css';
import { type Artifact, OpenArtifactContext } from '../components/artifact';
import { ChatArtifact } from '../components/ChatArtifact';
import { ChatInput, type ChatInputHandle } from '../components/ChatInput';
import { ChatMessage } from '../components/ChatMessage';
import { ChatPanel } from '../components/ChatPanel';
import { ChatScrollButton } from '../components/ChatScrollButton';
import { ChatSessions } from '../components/ChatSessions';
import { ChatUsageBar } from '../components/ChatUsageBar';
import {
    MessageScroller,
    MessageScrollerContent,
    MessageScrollerItem,
    MessageScrollerProvider,
    MessageScrollerViewport,
} from '../components/ui/message-scroller';

type Props = {
    conversationId: string | null;
    /** The newest messages only: older ones load as the reader scrolls up. */
    initialMessages: UIMessage[];
    hasOlder: boolean;
    /** This month's messages against the plan's limit; null without one. */
    usage: Usage | null;
    /** The models the admin offers. Fewer than two: no picker. */
    models: { label: string; model: string }[];
    defaultModel: string | null;
    /** WebMCP (beta), turned on in the admin: offer the tools to the visitor's browser agent. */
    webmcp: boolean;
};

const suggestions = [
    'What plan am I on?',
    'Draw a lighthouse at sunset',
    'Explain how streaming replies work',
    'Search the web for this week’s Laravel news',
];

function textOf(message: Pick<UIMessage, 'parts'>): string {
    return message.parts
        .filter((part) => part.type === 'text')
        .map((part) => part.text)
        .join('');
}

const focusInputSoon = (input: ChatInputHandle | null) => {
    // Not on touch screens, where focus opens the keyboard.
    if (window.matchMedia('(pointer: fine)').matches) {
        input?.focus();
    }
};

export default function Index(props: Props) {
    const t = useT();
    const page = usePage();
    const chatProps = page.props.chat as
        | {
              sessions_in?: string;
              sessions?: SessionList;
              retitle_at?: number[];
          }
        | undefined;

    // Where the chat list lives (`ai-chat.sessions`): here, in ChatPanel, or in the app sidebar.
    const listHere = chatProps?.sessions_in === 'page';
    // The phone's sheet closes once a chat is picked.
    const [listOpen, setListOpen] = useState(false);
    useEffect(() => setListOpen(false), [page.url]);

    const [input, setInput] = useState('');
    const [model, setModel] = useState(
        props.defaultModel ?? props.models[0]?.model ?? null,
    );
    const [sessionExpired, setSessionExpired] = useState(false);
    /** Why the server refused the message (the monthly limit, a message too long), in its own words. */
    const [problem, setProblem] = useState<string | null>(null);
    const [artifact, setArtifact] = useState<Artifact | null>(null);
    /** Bumped when another chat opens, so the scroller starts over at its newest question. */
    const [scrollKey, setScrollKey] = useState(0);
    /** The last reply, for screen readers once it has finished. */
    const [announcement, setAnnouncement] = useState('');
    // Counted as it is sent, not when the server answers; each reload of `usage` replaces it.
    const [usage, setUsage] = useState(props.usage);
    useEffect(() => setUsage(props.usage), [props.usage]);

    const chatInput = useRef<ChatInputHandle>(null);

    // What the transport and the SDK's callbacks read: they are made once, with the first render.
    const live = useRef({
        conversationId: props.conversationId,
        model,
        problem: null as string | null,
        props,
        sessions: chatProps?.sessions?.data ?? [],
        retitleAt: chatProps?.retitle_at ?? [],
        messages: props.initialMessages,
    });
    live.current.model = model;
    live.current.props = props;
    live.current.sessions = chatProps?.sessions?.data ?? [];
    live.current.retitleAt = chatProps?.retitle_at ?? [];
    /** A new chat's move onto its URL is in flight; a reload now would cancel it. */
    const adopting = useRef(false);

    // The SDK's callbacks are made once, with the first render: they only record what happened,
    // and the effects below act on it with the current state.
    const [finished, setFinished] = useState<{ sent: number } | null>(null);
    const [failed, setFailed] = useState(0);

    const refuse = (message: string) => {
        live.current.problem = message;
        setProblem(message);
    };

    const [chat] = useState(
        () =>
            new Chat<UIMessage>({
                messages: props.initialMessages,
                transport: new DefaultChatTransport({
                    api: route('ai-chat.stream'),
                    /**
                     * fetch follows the login redirect of an expired session and would hand the
                     * SDK a 200 login page; a real stream is never redirected.
                     */
                    fetch: async (request, init) => {
                        const response = await fetch(request, init);

                        if (
                            response.redirected ||
                            response.status === 401 ||
                            response.status === 419
                        ) {
                            setSessionExpired(true);

                            throw new Error('Session expired.');
                        }

                        // Refused before anything was stored (the monthly limit, a message too
                        // long): say why, not "could not be reached".
                        if (
                            response.status === 429 ||
                            response.status === 422
                        ) {
                            const { message } = (await response.json()) as {
                                message: string;
                            };
                            refuse(message);

                            throw new Error(message);
                        }

                        // A new chat is created on its first message: move onto its own URL.
                        // `only` refreshes the session list and keeps initialMessages out of the
                        // response, so the reset below leaves the streaming chat alone.
                        const id = response.headers.get('X-Conversation-Id');

                        if (id && id !== live.current.conversationId) {
                            live.current.conversationId = id;
                            adopting.current = true;
                            router.visit(route('ai-chat.show', id), {
                                replace: true,
                                preserveState: true,
                                preserveScroll: true,
                                only: ['chat'],
                                // A background move: a loading bar here reads as the page reloading.
                                showProgress: false,
                                onFinish: () => (adopting.current = false),
                            });
                        }

                        return response;
                    },
                    // The server checks the conversation belongs to the user before continuing it.
                    prepareSendMessagesRequest: ({ messages, trigger }) => ({
                        body: {
                            message: messages
                                .at(-1)
                                ?.parts.filter((part) => part.type === 'text')
                                .map((part) => part.text)
                                .join('\n'),
                            conversation_id: live.current.conversationId,
                            model: live.current.model,
                            // The server replaces the last turn instead of adding one.
                            regenerate: trigger === 'regenerate-message',
                        },
                        headers: { 'X-XSRF-TOKEN': csrfToken() },
                    }),
                }),
                onFinish: ({ message, messages: all }) => {
                    if (message.role === 'assistant') {
                        setAnnouncement(textOf(message));
                    }

                    setFinished({
                        sent: all.filter((m) => m.role === 'user').length,
                    });
                },
                onError: () => setFailed((count) => count + 1),
            }),
    );

    const { messages, setMessages, sendMessage, regenerate, stop, status } =
        useChat({ chat });
    live.current.messages = messages;

    /**
     * A reply was stored: updated_at moved, so the list order may have too. At a retitle
     * milestone a queued job is renaming the chat, so look again once it has had time to run.
     */
    useEffect(() => {
        if (!finished) {
            return;
        }

        // The move onto /chat/{id} reloads the list itself.
        if (!adopting.current) {
            // The message just stored counts against the month's allowance too.
            router.reload({ only: ['chat', 'usage'] });
        }

        if (live.current.retitleAt.includes(finished.sent)) {
            const timer = setTimeout(
                () => router.reload({ only: ['chat'] }),
                5000,
            );

            return () => clearTimeout(timer);
        }
    }, [finished]);

    // A refused message was never stored: take it back into the box to edit, and the count back
    // from the server.
    useEffect(() => {
        if (!failed) {
            return;
        }

        // Back to the server's last count, then ask again: a reply cut off mid-way may still
        // have been stored.
        setUsage(live.current.props.usage);

        if (!adopting.current) {
            router.reload({ only: ['usage'] });
        }

        const current = live.current.messages;
        const last = current.findLastIndex(
            (message) => message.role === 'user',
        );

        if (live.current.problem && last !== -1) {
            setInput(textOf(current[last]));
            setMessages(current.slice(0, last));
        }
    }, [failed, setMessages]);

    const busy = status === 'submitted' || status === 'streaming';
    const lastQuestion = messages.findLast(
        (message) => message.role === 'user',
    )?.id;

    // Messages are `content-visibility: auto` (MessageScrollerItem), sized at a 10rem estimate
    // until laid out. A message arriving now is laid out at its real size first, then joins them
    // once the browser has remembered it: sized by the estimate, a new question was placed by the
    // scroller off its spot and the view dropped and jumped back. Loaded ones are settled from
    // the start.
    const [settled, setSettled] = useState(
        () => new Set(props.initialMessages.map((message) => message.id)),
    );
    const settle = useCallback(
        (ids: string[]) =>
            setSettled((current) =>
                ids.every((id) => current.has(id))
                    ? current
                    : new Set([...current, ...ids]),
            ),
        [],
    );
    useEffect(() => {
        const fresh = messages
            .map((message) => message.id)
            .filter((id) => !settled.has(id));

        // Two frames: one to lay it out, one for the browser to keep its size. Runs on every
        // streamed chunk too; settling an id twice changes nothing.
        if (fresh.length) {
            requestAnimationFrame(() =>
                requestAnimationFrame(() => settle(fresh)),
            );
        }
    }, [messages, settled, settle]);

    // Older messages load when the marker above them scrolls into view, and go before the ones
    // shown. The scroller keeps what the reader sees in place (preserve-scroll-on-prepend).
    const [hasOlder, setHasOlder] = useState(props.hasOlder);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const olderMarker = useRef<HTMLParagraphElement>(null);
    const loading = useRef(false);

    const markerInView = () => {
        const marker = olderMarker.current?.getBoundingClientRect();
        const viewport = olderMarker.current
            ?.closest('[data-slot=message-scroller-viewport]')
            ?.getBoundingClientRect();

        return (
            !!marker &&
            !!viewport &&
            marker.bottom > viewport.top &&
            marker.top < viewport.bottom
        );
    };

    const loadOlder = useCallback(async (): Promise<void> => {
        if (loading.current) {
            return;
        }

        loading.current = true;
        setLoadingOlder(true);

        try {
            // Page after page while the marker stays in view (short messages): the observer won't
            // fire again for it.
            for (;;) {
                const first = live.current.messages[0];
                const id = live.current.conversationId;

                if (!first || !id) {
                    return;
                }

                const response = await fetch(
                    route('ai-chat.history', {
                        conversation: id,
                        before: first.id,
                    }),
                    { headers: { Accept: 'application/json' } },
                );

                // A failure leaves the marker to try again when it next comes into view.
                if (!response.ok) {
                    return;
                }

                const older = (await response.json()) as {
                    messages: UIMessage[];
                    has_older: boolean;
                };

                // Another chat opened meanwhile: these belong to the one left.
                if (id !== live.current.conversationId) {
                    return;
                }

                settle(older.messages.map((message) => message.id));
                setMessages((current) => [...older.messages, ...current]);
                // An empty page can't move the cursor: asking again would fetch the same page forever.
                const more = older.has_older && older.messages.length > 0;
                setHasOlder(more);

                // Measured after the frames where the scroller restores the position: the
                // observer's last answer predates the prepend, and trusting it loaded a second
                // page nobody scrolled to.
                await new Promise(requestAnimationFrame);
                await new Promise(requestAnimationFrame);

                if (!more || !markerInView()) {
                    return;
                }
            }
        } finally {
            loading.current = false;
            setLoadingOlder(false);
        }
    }, [setMessages, settle]);

    useEffect(() => {
        const marker = olderMarker.current;

        if (!hasOlder || !marker) {
            return;
        }

        const observer = new IntersectionObserver(([entry]) => {
            if (entry?.isIntersecting) {
                loadOlder();
            }
        });
        observer.observe(marker);

        return () => observer.disconnect();
    }, [hasOlder, loadOlder, scrollKey]);

    // Another conversation (or a new chat) was opened: a full visit brings new initialMessages.
    const firstMessages = useRef(props.initialMessages);
    useEffect(() => {
        if (firstMessages.current === props.initialMessages) {
            return;
        }

        firstMessages.current = props.initialMessages;
        // A reply still streaming belongs to the chat being left.
        stop();
        live.current.conversationId = props.conversationId;
        settle(props.initialMessages.map((message) => message.id));
        setMessages(props.initialMessages);
        setHasOlder(props.hasOlder);
        setArtifact(null);
        live.current.problem = null;
        setProblem(null);
        setSessionExpired(false);
        setScrollKey((key) => key + 1);
        focusInputSoon(chatInput.current);
    }, [
        props.initialMessages,
        props.conversationId,
        props.hasOlder,
        setMessages,
        settle,
        stop,
    ]);

    // Back and forward restore the page as it was first loaded: a chat adopted from /chat comes
    // back empty, a revisited one without its later messages. Reload them.
    useEffect(
        () =>
            router.on('navigate', (event) => {
                if (event.detail.type === 'history') {
                    router.reload({
                        only: ['conversationId', 'initialMessages', 'hasOlder'],
                    });
                }
            }),
        [],
    );

    // Ready to type again once a reply ends.
    useEffect(() => {
        if (!busy) {
            focusInputSoon(chatInput.current);
        }
    }, [busy]);

    // Escape stops the reply, unless it is closing a dialog or the side panel.
    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (
                event.key === 'Escape' &&
                busy &&
                !document.querySelector('[role="dialog"], [role="alertdialog"]')
            ) {
                stop();
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [busy, stop]);

    function send(text: string = input): void {
        text = text.trim();

        if (!text || busy) {
            return;
        }

        setInput('');
        live.current.problem = null;
        setProblem(null);
        setUsage((counted) =>
            counted ? { ...counted, used: counted.used + 1 } : counted,
        );
        sendMessage({ text });
    }

    // The visitor's browser agent can drive this chat through WebMCP while the page is open.
    const sendRef = useRef(send);
    sendRef.current = send;
    // WebMCP is beta: only once an admin has turned it on (`webmcp`).
    useEffect(() => {
        if (!props.webmcp) {
            return;
        }

        return registerWebMcpTools(
            chatTools({
                conversationId: () => live.current.conversationId,
                sessions: () => live.current.sessions,
                messages: () =>
                    live.current.messages.map((message) => ({
                        role: message.role,
                        text: textOf(message),
                    })),
                send: async (text) => sendRef.current(text),
                open: (id) => router.visit(route('ai-chat.show', id)),
            }),
        );
    }, [props.webmcp]);

    const last = messages.at(-1);

    return (
        // With the list on this page (`ai-chat.sessions` = page) the app sidebar steps back to its icons.
        <AppLayout
            title={t('Chat')}
            resizable={!listHere}
            collapseSidebar={listHere}
        >
            <OpenArtifactContext.Provider value={setArtifact}>
                <div className="flex h-full min-h-0" data-chat-page>
                    {listHere && <ChatPanel className="hidden md:flex" />}
                    <section className="flex min-w-0 flex-1 flex-col">
                        {/* On a phone the panel is a sheet. */}
                        {listHere && (
                            <div className="flex items-center border-b px-2 py-1 md:hidden">
                                <Sheet
                                    open={listOpen}
                                    onOpenChange={setListOpen}
                                >
                                    <SheetTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            data-testid="chat-list-open"
                                        >
                                            <IconHistory />
                                            {t('Chats')}
                                        </Button>
                                    </SheetTrigger>
                                    {/* Radix focuses the first field, skipping links: the search box,
                                        which brings up a phone's keyboard. The sheet takes focus instead. */}
                                    <SheetContent
                                        side="left"
                                        className="w-72 gap-0 p-0"
                                        onOpenAutoFocus={(event) =>
                                            event.preventDefault()
                                        }
                                    >
                                        <SheetTitle className="sr-only">
                                            {t('Chats')}
                                        </SheetTitle>
                                        <SidebarProvider className="min-h-0 flex-1">
                                            <Sidebar
                                                collapsible="none"
                                                className="bg-background w-full"
                                            >
                                                <SidebarContent>
                                                    <ChatSessions />
                                                </SidebarContent>
                                            </Sidebar>
                                        </SidebarProvider>
                                    </SheetContent>
                                </Sheet>
                            </div>
                        )}
                        {/* Opens at the end, and a new question goes there (ChatScrollButton); nothing
                            else moves the view. No anchors: holding the question at the top took a
                            spacer under the messages, a blank screen that, shrinking, pulled the view
                            about. No auto-scroll: chasing the reply moved the text away.
                            scrollEdgeThreshold: the pb-48 gap (192px) plus the default 8, so "at the
                            end" means the last message is in view, and the blank gap alone never
                            shows the ↓ button. */}
                        <MessageScrollerProvider
                            key={scrollKey}
                            defaultScrollPosition="end"
                            scrollEdgeThreshold={200}
                        >
                            <MessageScroller className="flex-1">
                                <MessageScrollerViewport>
                                    {/* Outside the content: the scroller treats each of its children as a message. */}
                                    {hasOlder && (
                                        <p
                                            ref={olderMarker}
                                            className={cn(
                                                'text-muted-foreground pt-4 text-center text-xs',
                                                loadingOlder && 'shimmer',
                                            )}
                                            data-testid="chat-older"
                                        >
                                            {t('Loading older messages…')}
                                        </p>
                                    )}
                                    {/* pb-48: a fixed gap under the last message. Fixed, it never shrinks and pulls the view. */}
                                    <MessageScrollerContent
                                        aria-busy={busy}
                                        className="mx-auto w-full max-w-3xl px-4 pt-6 pb-48"
                                    >
                                        {messages.length === 0 && (
                                            <div
                                                className="mt-16 flex flex-col items-center gap-3 text-center"
                                                data-testid="chat-empty"
                                            >
                                                <IconSparkles className="text-muted-foreground size-8" />
                                                <h1 className="text-xl font-semibold">
                                                    {t('What can I help with?')}
                                                </h1>
                                                <p className="text-muted-foreground text-sm">
                                                    {t(
                                                        'Ask a question, search the web or create an image.',
                                                    )}
                                                </p>
                                                <div
                                                    className="mt-4 flex max-w-xl flex-wrap justify-center gap-2"
                                                    data-testid="chat-suggestions"
                                                >
                                                    {suggestions.map(
                                                        (suggestion) => (
                                                            <Button
                                                                key={suggestion}
                                                                variant="outline"
                                                                size="sm"
                                                                className="rounded-full font-normal"
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    send(
                                                                        t(
                                                                            suggestion,
                                                                        ),
                                                                    )
                                                                }
                                                            >
                                                                {t(suggestion)}
                                                            </Button>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {messages.map((message, index) => (
                                            <MessageScrollerItem
                                                key={message.id}
                                                messageId={message.id}
                                                className={cn(
                                                    !settled.has(message.id) &&
                                                        '[content-visibility:visible]',
                                                )}
                                            >
                                                <ChatMessage
                                                    message={message}
                                                    streaming={
                                                        busy &&
                                                        index ===
                                                            messages.length - 1
                                                    }
                                                    last={
                                                        index ===
                                                        messages.length - 1
                                                    }
                                                    onRetry={() => regenerate()}
                                                />
                                            </MessageScrollerItem>
                                        ))}

                                        {/* Sent, and the reply hasn't started: an empty reply shows the waiting line it will keep. */}
                                        {busy && last?.role === 'user' && (
                                            <ChatMessage
                                                message={{
                                                    id: 'pending',
                                                    role: 'assistant',
                                                    parts: [],
                                                }}
                                                streaming
                                                data-testid="chat-pending"
                                            />
                                        )}

                                        {status === 'error' && (
                                            <div
                                                className="border-destructive/40 text-destructive flex items-center justify-between gap-4 rounded-md border px-4 py-3 text-sm"
                                                data-testid="chat-error"
                                                role="alert"
                                            >
                                                {problem ? (
                                                    <span data-testid="chat-limit">
                                                        {problem}
                                                    </span>
                                                ) : (
                                                    <span>
                                                        {sessionExpired
                                                            ? t(
                                                                  'Your session has expired. Reload the page to sign in again.',
                                                              )
                                                            : t(
                                                                  'The assistant could not be reached. Please try again.',
                                                              )}
                                                    </span>
                                                )}
                                                {!sessionExpired &&
                                                    !problem && (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                regenerate()
                                                            }
                                                        >
                                                            {t('Try again')}
                                                        </Button>
                                                    )}
                                            </div>
                                        )}
                                    </MessageScrollerContent>
                                </MessageScrollerViewport>
                                <ChatScrollButton
                                    busy={busy}
                                    question={lastQuestion}
                                />
                            </MessageScroller>
                        </MessageScrollerProvider>

                        {/* Read out once a reply has finished, not word by word. */}
                        <p
                            className="sr-only"
                            aria-live="polite"
                            data-testid="chat-announcement"
                        >
                            {announcement}
                        </p>

                        <ChatInput
                            ref={chatInput}
                            value={input}
                            onValueChange={setInput}
                            model={model}
                            onModelChange={setModel}
                            models={props.models}
                            busy={busy}
                            usage={usage}
                            className="mx-auto w-full max-w-3xl px-4 pb-4"
                            top={<ChatUsageBar usage={usage} />}
                            onSend={() => send()}
                            onStop={() => stop()}
                        />
                    </section>

                    {artifact && (
                        <ChatArtifact
                            artifact={artifact}
                            onClose={() => setArtifact(null)}
                        />
                    )}
                </div>
            </OpenArtifactContext.Provider>
        </AppLayout>
    );
}
