<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/saucebase';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { Chat } from '@ai-sdk/vue';
import { router, usePage } from '@inertiajs/vue3';
import { DefaultChatTransport, type UIMessage } from 'ai';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import IconSend from '~icons/heroicons/paper-airplane';
import IconSparkles from '~icons/heroicons/sparkles';
import IconStop from '~icons/heroicons/stop';
import ChatMessage from '../components/ChatMessage.vue';
import ChatSessions, { type ChatSession } from '../components/ChatSessions.vue';
import { chatTools } from '../../lib/chatTools';
import { csrfToken } from '../../lib/http';
import { registerWebMcpTools } from '../../lib/webmcp';

const props = defineProps<{
    conversationId: string | null;
    initialMessages: UIMessage[];
    /** The models the admin offers. Fewer than two: no picker. */
    models: { label: string; model: string }[];
    defaultModel: string | null;
}>();

const page = usePage();
const sessions = computed(() => (page.props.chat as { sessions: ChatSession[] } | undefined)?.sessions ?? []);

const conversationId = ref(props.conversationId);
const input = ref('');
const model = ref(props.defaultModel ?? props.models[0]?.model ?? null);
const sessionExpired = ref(false);
const limitMessage = ref<string | null>(null);
const scroller = ref<HTMLElement>();

/**
 * fetch follows the login redirect of an expired session and would hand the
 * SDK a 200 login page; a real stream is never redirected.
 */
/** A new chat's move onto its URL is in flight; a reload now would cancel it. */
let adopting = false;

async function guardedFetch(request: RequestInfo | URL, init?: RequestInit): Promise<Response> {
    const response = await fetch(request, init);

    if (response.redirected || response.status === 401 || response.status === 419) {
        sessionExpired.value = true;

        throw new Error('Session expired.');
    }

    // The monthly allowance is used up: say so instead of "could not be reached".
    if (response.status === 429) {
        limitMessage.value = ((await response.json()) as { message: string }).message;

        throw new Error(limitMessage.value);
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
            onFinish: () => (adopting = false),
        });
    }

    return response;
}

// `?scenario=` pins a canned reply; it does nothing unless the server is in test mode.
const scenario = new URLSearchParams(window.location.search).get('scenario');

const chat = new Chat({
    messages: props.initialMessages,
    transport: new DefaultChatTransport({
        api: route('ai-chat.stream') + (scenario ? `?scenario=${encodeURIComponent(scenario)}` : ''),
        fetch: guardedFetch,
        // The server checks the conversation belongs to the user before continuing it.
        prepareSendMessagesRequest: ({ messages }) => ({
            body: {
                message: messages
                    .at(-1)
                    ?.parts.filter((part) => part.type === 'text')
                    .map((part) => part.text)
                    .join('\n'),
                conversation_id: conversationId.value,
                model: model.value,
            },
            headers: { 'X-XSRF-TOKEN': csrfToken() },
        }),
    }),
    onFinish: refreshSessions,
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
        conversationId.value = props.conversationId;
        chat.messages = messages;
    },
);

watch(
    () => chat.messages.at(-1)?.parts.length,
    () => nextTick(() => scroller.value?.scrollTo({ top: scroller.value.scrollHeight })),
);

function send(): void {
    const text = input.value.trim();

    if (!text || busy.value) {
        return;
    }

    input.value = '';
    limitMessage.value = null;
    chat.sendMessage({ text });
}

function textOf(message: UIMessage): string {
    return message.parts
        .filter((part) => part.type === 'text')
        .map((part) => part.text)
        .join('');
}

// The visitor's browser agent can drive this chat through WebMCP while the page is open.
let withdrawTools = () => {};

onMounted(() => {
    withdrawTools = registerWebMcpTools(
        chatTools({
            conversationId: () => conversationId.value,
            sessions: () => sessions.value,
            messages: () => chat.messages.map((message) => ({ role: message.role, text: textOf(message) })),
            send: (text) => chat.sendMessage({ text }),
            open: (id) => router.visit(route('ai-chat.show', id)),
        }),
    );
});

onBeforeUnmount(() => withdrawTools());

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}
</script>

<template>
    <AppLayout :title="$t('Chat')">
        <div class="flex h-[calc(100svh-3.5rem)]">
            <aside class="hidden w-64 shrink-0 border-r md:block">
                <ChatSessions :sessions="sessions" :active-id="conversationId" />
            </aside>

            <section class="flex min-w-0 flex-1 flex-col">
                <div ref="scroller" class="flex-1 overflow-y-auto">
                    <div class="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-6">
                        <EmptyState
                            v-if="chat.messages.length === 0"
                            :title="$t('What can I help with?')"
                            :description="$t('Ask a question, search the web or create an image.')"
                            class="mt-16"
                        >
                            <template #icon><IconSparkles /></template>
                        </EmptyState>

                        <ChatMessage
                            v-for="(message, index) in chat.messages"
                            :key="message.id"
                            :message="message"
                            :streaming="busy && index === chat.messages.length - 1"
                        />

                        <p v-if="chat.status === 'submitted'" class="text-muted-foreground animate-pulse text-sm">
                            {{ $t('Thinking…') }}
                        </p>

                        <div
                            v-if="chat.status === 'error'"
                            class="border-destructive/40 text-destructive flex items-center justify-between gap-4 rounded-md border px-4 py-3 text-sm"
                            data-testid="chat-error"
                            role="alert"
                        >
                            <span v-if="limitMessage" data-testid="chat-limit">{{ limitMessage }}</span>
                            <span v-else-if="sessionExpired">{{ $t('Your session has expired. Reload the page to sign in again.') }}</span>
                            <span v-else>{{ $t('The assistant could not be reached. Please try again.') }}</span>
                            <Button v-if="!sessionExpired && !limitMessage" variant="outline" size="sm" @click="chat.regenerate()">
                                {{ $t('Try again') }}
                            </Button>
                        </div>
                    </div>
                </div>

                <form class="mx-auto w-full max-w-3xl px-4 pb-4" @submit.prevent="send">
                    <div class="bg-background flex items-end gap-2 rounded-2xl border p-2 shadow-xs">
                        <Textarea
                            v-model="input"
                            :placeholder="$t('Message the assistant')"
                            :aria-label="$t('Message')"
                            rows="1"
                            class="max-h-48 min-h-10 resize-none border-0 shadow-none focus-visible:ring-0"
                            data-testid="chat-input"
                            @keydown="onKeydown"
                        />
                        <!-- eslint-disable-next-line vuejs-accessibility/form-control-has-label -- Select renders no control; SelectTrigger is the labelled combobox. -->
                        <Select v-if="models.length > 1" v-model="model">
                            <SelectTrigger :aria-label="$t('Model')" class="w-auto border-0 shadow-none" data-testid="chat-model">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="option in models" :key="option.model" :value="option.model">
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            v-if="busy"
                            type="button"
                            size="icon"
                            variant="secondary"
                            :aria-label="$t('Stop')"
                            data-testid="chat-stop"
                            @click="chat.stop()"
                        >
                            <IconStop />
                        </Button>
                        <Button v-else type="submit" size="icon" :aria-label="$t('Send')" :disabled="!input.trim()" data-testid="chat-send">
                            <IconSend />
                        </Button>
                    </div>
                </form>
            </section>
        </div>
    </AppLayout>
</template>
