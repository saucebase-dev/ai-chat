<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';
import IconClose from '~icons/heroicons/x-mark';

/**
 * A strip above the message box, tucked behind its top edge: a notice, a mode, a
 * shortcut. Goes in ChatInput's `top` slot. Its content is the slot (text or any
 * component); colours come in through `class` (`bg-orange-700 text-white`).
 */
const props = defineProps<{
    class?: HTMLAttributes['class'];
    /** Shows a ✕ that emits `dismiss`; the page decides whether the bar comes back. */
    dismissible?: boolean;
}>();

defineEmits<{ dismiss: [] }>();
</script>

<template>
    <!-- pb-6/-mb-4: its bottom runs under the box, which is positioned and paints over it. -->
    <div
        role="status"
        :class="
            cn(
                'bg-muted text-muted-foreground animate-in fade-in slide-in-from-bottom-2 mx-3 -mb-4 flex items-center gap-2 rounded-t-2xl px-4 pt-2 pb-6 text-sm motion-reduce:animate-none',
                props.class,
            )
        "
    >
        <div class="flex min-w-0 flex-1 items-center gap-2">
            <slot />
        </div>
        <button
            v-if="dismissible"
            type="button"
            :aria-label="$t('Dismiss')"
            class="focus-visible:ring-ring/50 -mr-1.5 shrink-0 rounded-md p-1 opacity-70 outline-none hover:opacity-100 focus-visible:opacity-100 focus-visible:ring-3"
            @click="$emit('dismiss')"
        >
            <IconClose class="size-4" />
        </button>
    </div>
</template>
