<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { Chat } from '@ai-sdk/vue';
import { router, usePage } from '@inertiajs/vue3';
import { DefaultChatTransport, type UIMessage } from 'ai';
import { onKeyStroke, useIntersectionObserver } from '@vueuse/core';
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, useTemplateRef, watch } from 'vue';
import IconSparkles from '~icons/heroicons/sparkles';
import type { Artifact } from '../components/artifact';
import { openArtifactKey } from '../components/artifact';
import ChatArtifact from '../components/ChatArtifact.vue';
import ChatInput from '../components/ChatInput.vue';
import ChatMessage from '../components/ChatMessage.vue';
import ChatUsageBar from '../components/ChatUsageBar.vue';
import {
    MessageScroller,
    MessageScrollerButton,
    MessageScrollerContent,
    MessageScrollerItem,
    MessageScrollerProvider,
    MessageScrollerViewport,
} from '../components/ui/message-scroller';
import { chatTools } from '../../lib/chatTools';
import { csrfToken } from '../../lib/http';
import type { SessionList } from '../../lib/sessions';
import type { Usage } from '../../lib/usage';
import { registerWebMcpTools } from '../../lib/webmcp';

const props = defineProps<{
    conversationId: string | null;
    /** The newest messages only: older ones load as the reader scrolls up. */
    initialMessages: UIMessage[];
    hasOlder: boolean;
    /** This month's messages against the plan's limit; null without one. */
    usage: Usage | null;
    /** The models the admin offers. Fewer than two: no picker. */
    models: { label: string; model: string }[];
    defaultModel: string | null;
}>();

const page = usePage();
const sessions = computed(() => (page.props.chat as { sessions?: SessionList } | undefined)?.sessions?.data ?? []);

const conversationId = ref(props.conversationId);
const input = ref('');
const model = ref(props.defaultModel ?? props.models[0]?.model ?? null);
const sessionExpired = ref(false);
/** Why the server refused the message (the monthly limit, a message too long), in its own words. */
const problem = ref<string | null>(null);
const artifact = ref<Artifact | null>(null);
const chatInput = useTemplateRef<InstanceType<typeof ChatInput>>('chatInput');
/** Bumped when another chat opens, so the scroller starts over at its newest question. */
const scrollKey = ref(0);
/** The last reply, for screen readers once it has finished. */
const announcement = ref('');

provide(openArtifactKey, (opened) => (artifact.value = opened));

/** A new chat's move onto its URL is in flight; a reload now would cancel it. */
let adopting = false;

/**
 * fetch follows the login redirect of an expired session and would hand the
 * SDK a 200 login page; a real stream is never redirected.
 */
async function guardedFetch(request: RequestInfo | URL, init?: RequestInit): Promise<Response> {
    const response = await fetch(request, init);

    if (response.redirected || response.status === 401 || response.status === 419) {
        sessionExpired.value = true;

        throw new Error('Session expired.');
    }

    // Refused before anything was stored (the monthly limit, a message too long): say why, not "could not be reached".
    if (response.status === 429 || response.status === 422) {
        problem.value = ((await response.json()) as { message: string }).message;

        throw new Error(problem.value);
    }

    // A new chat is created on its first message: move onto its own URL. `only`
    // refreshes the session list and keeps initialMessages out of the
    // response, so the reset watcher below leaves the streaming chat alone.
    const id = response.headers.get('X-Conversation-Id');

    if (id && id !== conversationId.value) {
        conversationId.value = id;
        adopting = true;
        router.visit(route('ai-chat.show', id), {
            replace: true,
            preserveState: true,
            preserveScroll: true,
            only: ['chat'],
            // A background move: a loading bar here reads as the page reloading.
            showProgress: false,
            onFinish: () => (adopting = false),
        });
    }

    return response;
}

const chat = new Chat({
    messages: props.initialMessages,
    transport: new DefaultChatTransport({
        api: route('ai-chat.stream'),
        fetch: guardedFetch,
        // The server checks the conversation belongs to the user before continuing it.
        prepareSendMessagesRequest: ({ messages, trigger }) => ({
            body: {
                message: messages
                    .at(-1)
                    ?.parts.filter((part) => part.type === 'text')
                    .map((part) => part.text)
                    .join('\n'),
                conversation_id: conversationId.value,
                model: model.value,
                // The server replaces the last turn instead of adding one.
                regenerate: trigger === 'regenerate-message',
            },
            headers: { 'X-XSRF-TOKEN': csrfToken() },
        }),
    }),
    onFinish: () => {
        // Nothing to read when switching chats stopped the reply.
        if (chat.lastMessage?.role === 'assistant') {
            announcement.value = textOf(chat.lastMessage);
        }

        refreshSessions();
    },
    // A refused message was never stored: take it back into the box to edit, and the count back from the server.
    onError: () => {
        // Back to the server's last count, then ask again: a reply cut off mid-way may still have been stored.
        usage.value = props.usage;

        if (!adopting) {
            router.reload({ only: ['usage'] });
        }

        const last = chat.messages.findLastIndex((message) => message.role === 'user');

        if (problem.value && last !== -1) {
            input.value = textOf(chat.messages[last]);
            chat.messages = chat.messages.slice(0, last);
        }
    },
});

/**
 * updated_at moved, so the list order may have too. At a retitle milestone a
 * queued job is renaming the chat, so look again once it has had time to run.
 */
function refreshSessions(): void {
    // The move onto /chat/{id} reloads the list itself.
    if (!adopting) {
        // The message just stored counts against the month's allowance too.
        router.reload({ only: ['chat', 'usage'] });
    }

    const milestones = (page.props.chat as { retitle_at?: number[] } | undefined)?.retitle_at ?? [];
    const sent = chat.messages.filter((message) => message.role === 'user').length;

    if (milestones.includes(sent)) {
        setTimeout(() => router.reload({ only: ['chat'] }), 5000);
    }
}

const busy = computed(() => chat.status === 'submitted' || chat.status === 'streaming');

// Counted as it is sent, not when the server answers; each reload of `usage` replaces it with the server's count.
const usage = ref(props.usage);
watch(
    () => props.usage,
    (counted) => (usage.value = counted),
);

// Older messages load when the marker above them scrolls into view, and go before the
// ones shown. The scroller keeps what the reader sees in place (preserve-scroll-on-prepend).
const hasOlder = ref(props.hasOlder);
const loadingOlder = ref(false);
const olderMarker = useTemplateRef<HTMLElement>('olderMarker');
let markerVisible = false;
useIntersectionObserver(olderMarker, ([entry]) => {
    markerVisible = entry?.isIntersecting ?? false;

    if (markerVisible) {
        loadOlder();
    }
});

async function loadOlder(): Promise<void> {
    const first = chat.messages[0];

    if (!hasOlder.value || loadingOlder.value || !first || !conversationId.value) {
        return;
    }

    const id = conversationId.value;
    loadingOlder.value = true;
    let failed = false;

    try {
        const response = await fetch(route('ai-chat.history', { conversation: id, before: first.id }), {
            headers: { Accept: 'application/json' },
        });
        failed = !response.ok;
        const older = failed ? null : ((await response.json()) as { messages: UIMessage[]; has_older: boolean });

        // Another chat opened meanwhile: these belong to the one left (its marker is checked below).
        if (older && id === conversationId.value) {
            chat.messages = [...older.messages, ...chat.messages];
            // An empty page can't move the cursor: asking again would fetch the same page forever.
            hasOlder.value = older.has_older && older.messages.length > 0;
        }
    } finally {
        loadingOlder.value = false;
    }

    // A failure leaves the marker to try again when it next comes into view.
    if (failed) {
        return;
    }

    // Still in view (short messages, or the chat opened meanwhile): the observer won't fire again, so load now.
    await nextTick();

    if (markerVisible) {
        loadOlder();
    }
}

// Another conversation (or a new chat) was opened: a full visit brings new initialMessages.
watch(
    () => props.initialMessages,
    (messages) => {
        // A reply still streaming belongs to the chat being left.
        chat.stop();
        conversationId.value = props.conversationId;
        chat.messages = messages;
        hasOlder.value = props.hasOlder;
        artifact.value = null;
        problem.value = null;
        sessionExpired.value = false;
        scrollKey.value++;
        focusInput();
    },
);

// Back and forward restore the page as it was first loaded: a chat adopted from
// /chat comes back empty, a revisited one without its later messages. Reload them.
const stopListening = router.on('navigate', (event) => {
    if (event.detail.type === 'history') {
        router.reload({ only: ['conversationId', 'initialMessages', 'hasOlder'] });
    }
});

// Ready to type again once a reply ends. Not on touch screens, where focus opens the keyboard.
watch(busy, (now) => !now && focusInput());

function focusInput(): void {
    if (window.matchMedia('(pointer: fine)').matches) {
        chatInput.value?.focus();
    }
}

// Escape stops the reply, unless it is closing a dialog or the side panel.
onKeyStroke('Escape', () => {
    if (busy.value && !document.querySelector('[role="dialog"], [role="alertdialog"]')) {
        chat.stop();
    }
});

function send(text: string = input.value): void {
    text = text.trim();

    if (!text || busy.value) {
        return;
    }

    input.value = '';
    problem.value = null;

    if (usage.value) {
        usage.value = { ...usage.value, used: usage.value.used + 1 };
    }

    chat.sendMessage({ text });
}

const suggestions = [
    'What plan am I on?',
    'Draw a lighthouse at sunset',
    'Explain how streaming replies work',
    'Search the web for this week’s Laravel news',
];

function textOf(message: UIMessage): string {
    return message.parts
        .filter((part) => part.type === 'text')
        .map((part) => part.text)
        .join('');
}

// The visitor's browser agent can drive this chat through WebMCP while the page is open.
let withdrawTools = () => {};

onMounted(() => {
    focusInput();
    withdrawTools = registerWebMcpTools(
        chatTools({
            conversationId: () => conversationId.value,
            sessions: () => sessions.value,
            messages: () =>
                chat.messages.map((message) => ({
                    role: message.role,
                    text: textOf(message),
                })),
            send: async (text) => send(text),
            open: (id) => router.visit(route('ai-chat.show', id)),
        }),
    );
});

onBeforeUnmount(() => {
    withdrawTools();
    stopListening();
});
</script>

<template>
    <AppLayout :title="$t('Chat')">
        <div class="flex h-full min-h-0" data-chat-page>
            <section class="flex min-w-0 flex-1 flex-col">
                <!-- Opens on the newest question when a chat loads, then follows the reply while the reader stays at the bottom. -->
                <MessageScrollerProvider :key="scrollKey" auto-scroll default-scroll-position="last-anchor">
                    <MessageScroller class="flex-1">
                        <MessageScrollerViewport>
                            <!-- Outside the content: the scroller treats each of its children as a message. -->
                            <p
                                v-if="hasOlder"
                                ref="olderMarker"
                                class="text-muted-foreground pt-4 text-center text-xs"
                                :class="{ shimmer: loadingOlder }"
                                data-testid="chat-older"
                            >
                                {{ $t('Loading older messages…') }}
                            </p>
                            <MessageScrollerContent :aria-busy="busy" class="mx-auto w-full max-w-3xl px-4 py-6">
                                <div
                                    v-if="chat.messages.length === 0"
                                    class="mt-16 flex flex-col items-center gap-3 text-center"
                                    data-testid="chat-empty"
                                >
                                    <IconSparkles class="text-muted-foreground size-8" />
                                    <h1 class="text-xl font-semibold">
                                        {{ $t('What can I help with?') }}
                                    </h1>
                                    <p class="text-muted-foreground text-sm">
                                        {{ $t('Ask a question, search the web or create an image.') }}
                                    </p>
                                    <div class="mt-4 flex max-w-xl flex-wrap justify-center gap-2" data-testid="chat-suggestions">
                                        <Button
                                            v-for="suggestion in suggestions"
                                            :key="suggestion"
                                            variant="outline"
                                            size="sm"
                                            class="rounded-full font-normal"
                                            :disabled="busy"
                                            @click="send($t(suggestion))"
                                        >
                                            {{ $t(suggestion) }}
                                        </Button>
                                    </div>
                                </div>

                                <MessageScrollerItem
                                    v-for="(message, index) in chat.messages"
                                    :key="message.id"
                                    :message-id="message.id"
                                    :scroll-anchor="message.role === 'user'"
                                    :class="{
                                        // While a turn arrives, its two messages lay out at once: under `auto` a new one is sized
                                        // at its 10rem estimate for a frame, and what follows jumps. Only then: it upsets the
                                        // scroller's position on a prepend of older messages.
                                        '[content-visibility:visible]': busy && index >= chat.messages.length - 2,
                                    }"
                                >
                                    <ChatMessage
                                        :message="message"
                                        :streaming="busy && index === chat.messages.length - 1"
                                        :last="index === chat.messages.length - 1"
                                        @retry="chat.regenerate()"
                                    />
                                </MessageScrollerItem>

                                <!-- Sent, and the reply hasn't started: an empty reply shows the waiting line it will keep. -->
                                <ChatMessage
                                    v-if="busy && chat.messages.at(-1)?.role === 'user'"
                                    :message="{ id: 'pending', role: 'assistant', parts: [] }"
                                    streaming
                                    data-testid="chat-pending"
                                />

                                <div
                                    v-if="chat.status === 'error'"
                                    class="border-destructive/40 text-destructive flex items-center justify-between gap-4 rounded-md border px-4 py-3 text-sm"
                                    data-testid="chat-error"
                                    role="alert"
                                >
                                    <span v-if="problem" data-testid="chat-limit">{{ problem }}</span>
                                    <span v-else-if="sessionExpired">{{
                                        $t('Your session has expired. Reload the page to sign in again.')
                                    }}</span>
                                    <span v-else>{{ $t('The assistant could not be reached. Please try again.') }}</span>
                                    <Button v-if="!sessionExpired && !problem" variant="outline" size="sm" @click="chat.regenerate()">
                                        {{ $t('Try again') }}
                                    </Button>
                                </div>
                            </MessageScrollerContent>
                        </MessageScrollerViewport>
                        <MessageScrollerButton direction="end" />
                    </MessageScroller>
                </MessageScrollerProvider>

                <!-- Read out once a reply has finished, not word by word. -->
                <p class="sr-only" aria-live="polite" data-testid="chat-announcement">{{ announcement }}</p>

                <ChatInput
                    ref="chatInput"
                    v-model="input"
                    v-model:model="model"
                    :models="models"
                    :busy="busy"
                    :usage="usage"
                    class="mx-auto w-full max-w-3xl px-4 pb-4"
                    @send="send()"
                    @stop="chat.stop()"
                >
                    <template #top>
                        <ChatUsageBar :usage="usage" />
                    </template>
                </ChatInput>
            </section>

            <ChatArtifact v-if="artifact" :artifact="artifact" @close="artifact = null" />
        </div>
    </AppLayout>
</template>

<style>
/*
 * The chat fills the window below the header and scrolls inside, never the page.
 * height: 1px makes the layout's min-height (the window, less an announcement
 * banner) a definite height its flex children can fill.
 */
[data-slot='sidebar-wrapper']:has([data-chat-page]) {
    height: 1px;
}

[data-slot='sidebar-inset']:has([data-chat-page]) {
    min-height: 0;
    overflow: hidden;
}

[data-slot='sidebar-inset'] > main:has([data-chat-page]) {
    display: flex;
    min-height: 0;
    flex-direction: column;
}

[data-slot='sidebar-inset'] > main:has([data-chat-page]) > .page-transition-wrapper {
    min-height: 0;
    flex: 1;
}
</style>
