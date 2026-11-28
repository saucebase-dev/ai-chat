<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { Chat } from '@ai-sdk/vue';
import { router, usePage } from '@inertiajs/vue3';
import { DefaultChatTransport, type UIMessage } from 'ai';
import { onKeyStroke } from '@vueuse/core';
import { computed, onBeforeUnmount, onMounted, provide, ref, useTemplateRef, watch } from 'vue';
import IconSparkles from '~icons/heroicons/sparkles';
import type { Artifact } from '../components/artifact';
import { openArtifactKey } from '../components/artifact';
import ChatArtifact from '../components/ChatArtifact.vue';
import ChatInput from '../components/ChatInput.vue';
import ChatMessage from '../components/ChatMessage.vue';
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
import { waitingForReply } from '../../lib/tools';
import type { Session } from '../../lib/sessions';
import { registerWebMcpTools } from '../../lib/webmcp';

const props = defineProps<{
    conversationId: string | null;
    initialMessages: UIMessage[];
    /** The models the admin offers. Fewer than two: no picker. */
    models: { label: string; model: string }[];
    defaultModel: string | null;
}>();

const page = usePage();
const sessions = computed(() => (page.props.chat as { sessions: Session[] } | undefined)?.sessions ?? []);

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
    // A refused message was never stored: take it back into the box to edit.
    onError: () => {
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
        router.reload({ only: ['chat'] });
    }

    const milestones = (page.props.chat as { retitle_at?: number[] } | undefined)?.retitle_at ?? [];
    const sent = chat.messages.filter((message) => message.role === 'user').length;

    if (milestones.includes(sent)) {
        setTimeout(() => router.reload({ only: ['chat'] }), 5000);
    }
}

const busy = computed(() => chat.status === 'submitted' || chat.status === 'streaming');

// Another conversation (or a new chat) was opened: a full visit brings new initialMessages.
watch(
    () => props.initialMessages,
    (messages) => {
        // A reply still streaming belongs to the chat being left.
        chat.stop();
        conversationId.value = props.conversationId;
        chat.messages = messages;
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
        router.reload({ only: ['conversationId', 'initialMessages'] });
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
                                >
                                    <ChatMessage
                                        :message="message"
                                        :streaming="busy && index === chat.messages.length - 1"
                                        :last="index === chat.messages.length - 1"
                                        @retry="chat.regenerate()"
                                    />
                                </MessageScrollerItem>

                                <p v-if="waitingForReply(chat.status, chat.messages)" class="text-muted-foreground shimmer text-sm">
                                    {{ $t('Thinking…') }}
                                </p>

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
                    class="mx-auto w-full max-w-3xl px-4 pb-4"
                    @send="send()"
                    @stop="chat.stop()"
                />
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
