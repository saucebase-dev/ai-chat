<script setup lang="ts">
import type { UIMessage } from 'ai';
import { computed } from 'vue';
import IconRetry from '~icons/heroicons/arrow-path';
import { imagesIn, showsNothing, sourcesIn, stepsIn, type Step } from '../../lib/tools';
import ChatImage from './ChatImage.vue';
import ChatMarkdown from './ChatMarkdown.vue';
import ChatSources from './ChatSources.vue';
import ChatSteps from './ChatSteps.vue';
import { Bubble, BubbleContent } from './ui/bubble';
import { Button } from './ui/button';
import { CodeBlockCopyButton } from './ui/code-block';
import { Message, MessageContent, MessageFooter } from './ui/message';

/** One turn of the conversation: the user's bubble, or the assistant's steps, answer and its actions. */
const props = defineProps<{
    message: Pick<UIMessage, 'id' | 'role' | 'parts'>;
    streaming?: boolean;
    /** The newest reply: it can be asked again. */
    last?: boolean;
}>();

defineEmits<{ retry: [] }>();

type Parts = Parameters<typeof stepsIn>[0];

const text = computed(() =>
    props.message.parts
        .filter((part) => part.type === 'text')
        .map((part) => part.text)
        .join(''),
);

const images = computed(() => imagesIn(props.message.parts as Parts));
const steps = computed(() => stepsIn(props.message.parts as Parts));
const sources = computed(() => sourcesIn(props.message.parts as Parts));

// Before the first words: the same line the reasoning will take over, so nothing moves.
const waiting: Step[] = [{ kind: 'reasoning', text: '', streaming: true }];
</script>

<template>
    <Message v-if="message.role === 'user'" align="end" data-testid="chat-message-user">
        <Bubble align="end" variant="muted">
            <BubbleContent class="whitespace-pre-wrap">{{ text }}</BubbleContent>
        </Bubble>
    </Message>
    <Message v-else class="group/reply" data-testid="chat-message-assistant">
        <MessageContent>
            <ChatSteps v-if="streaming && showsNothing(message.parts)" :steps="waiting" streaming />
            <ChatSteps v-else :steps="steps" :streaming="streaming" />
            <ChatImage v-for="image in images" :key="image.url" :image="image" />
            <ChatMarkdown v-if="text" :content="text" />
            <ChatSources :sources="sources" />
        </MessageContent>
        <MessageFooter
            v-if="text && !streaming"
            class="opacity-0 transition-opacity group-focus-within/reply:opacity-100 group-hover/reply:opacity-100 [@media(hover:none)]:opacity-100"
            :class="{ 'opacity-100': last }"
        >
            <CodeBlockCopyButton :value="text" :aria-label="$t('Copy reply')" data-testid="chat-copy" />
            <Button
                v-if="last"
                variant="ghost"
                size="icon-xs"
                :aria-label="$t('Ask again')"
                data-testid="chat-retry"
                @click="$emit('retry')"
            >
                <IconRetry />
            </Button>
        </MessageFooter>
    </Message>
</template>
