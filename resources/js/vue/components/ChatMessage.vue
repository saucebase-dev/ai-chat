<script setup lang="ts">
import type { UIMessage } from 'ai';
import { computed } from 'vue';
import { Markdown } from 'vue-stream-markdown';
import 'vue-stream-markdown/index.css';
import { imagesIn, stepsIn } from '../../lib/tools';
import ChatSteps from './ChatSteps.vue';

/** One turn of the conversation: the user's bubble, or the assistant's steps and answer. */
const props = defineProps<{
    message: Pick<UIMessage, 'id' | 'role' | 'parts'>;
    streaming?: boolean;
}>();

const text = computed(() =>
    props.message.parts
        .filter((part) => part.type === 'text')
        .map((part) => part.text)
        .join(''),
);

const images = computed(() => imagesIn(props.message.parts as Parameters<typeof imagesIn>[0]));
const steps = computed(() => stepsIn(props.message.parts as Parameters<typeof stepsIn>[0]));
</script>

<template>
    <div
        v-if="message.role === 'user'"
        class="bg-muted ml-auto max-w-[80%] rounded-2xl px-4 py-2 whitespace-pre-wrap"
        data-testid="chat-message-user"
    >
        {{ text }}
    </div>
    <div v-else class="flex flex-col gap-2" data-testid="chat-message-assistant">
        <ChatSteps :steps="steps" :streaming="streaming" />
        <img
            v-for="image in images"
            :key="image.url"
            :src="image.url"
            :alt="image.prompt"
            class="max-w-sm rounded-lg border"
            loading="lazy"
            data-testid="chat-image"
        />
        <!-- Animation off: per-word transitions cost seconds of layout on long replies. -->
        <Markdown
            v-if="text"
            :content="text"
            :enable-animate="false"
            class="[&>*:first-child]:mt-0! [&>*:last-child]:mb-0!"
        />
    </div>
</template>
