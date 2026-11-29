<script setup lang="ts">
import { watch } from 'vue';
import IconArrowDown from '~icons/heroicons/arrow-down';
import { MessageScrollerButton, useMessageScroller } from './ui/message-scroller';

/**
 * The end of the chat. A new question takes the view to the end once, so it shows above the
 * box; then the reply never drags the view, and while the end is out of view this button sits
 * over it, as in ChatGPT: dots while the reply streams below, then an arrow; either goes there.
 */
const props = defineProps<{
    busy?: boolean;
    /** How many questions the chat has: one more means one was just asked. */
    questions: number;
}>();

const { scrollToEnd } = useMessageScroller();

watch(
    () => props.questions,
    (now, before) => now > before && scrollToEnd({ behavior: 'smooth' }),
    { flush: 'post' },
);
</script>

<template>
    <MessageScrollerButton direction="end" class="shadow-sm">
        <span v-if="busy" class="flex items-center gap-0.5" data-testid="chat-dots">
            <span class="dot" />
            <span class="dot" />
            <span class="dot" />
        </span>
        <IconArrowDown v-else />
        <span class="sr-only">{{ busy ? $t('Generating response') : $t('Scroll to the end') }}</span>
    </MessageScrollerButton>
</template>

<style scoped>
/* A fixed travel: animate-bounce moves a quarter of the element's height, a 1px twitch on a 4px dot. */
.dot {
    width: 0.25rem;
    height: 0.25rem;
    border-radius: calc(infinity * 1px);
    background-color: currentColor;
    animation: dot-bounce 0.9s ease-in-out infinite;
}

/* Here, not in an [animation-delay:] utility: the unlayered shorthand above would reset it. */
.dot:nth-child(2) {
    animation-delay: 0.15s;
}

.dot:nth-child(3) {
    animation-delay: 0.3s;
}

@keyframes dot-bounce {
    0%,
    100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-4px);
    }
}

@media (prefers-reduced-motion: reduce) {
    .dot {
        animation: none;
    }
}
</style>
