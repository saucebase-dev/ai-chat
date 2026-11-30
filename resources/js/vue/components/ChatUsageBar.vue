<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useLocalStorage } from '@vueuse/core';
import { computed } from 'vue';
import { type Usage, usageState } from '../../lib/usage';
import ChatInputBar from './ChatInputBar.vue';

/**
 * The month's messages, above the box: a muted bar from 80% of the allowance (dismissed
 * until next month), an orange one at the limit, which stays.
 */
const props = defineProps<{ usage: Usage | null }>();

const state = computed(() => usageState(props.usage));
const month = () => new Date().toISOString().slice(0, 7);
// Read once mounted, so a server-rendered page hydrates with the bar it was rendered with.
const dismissed = useLocalStorage('ai-chat:usage-dismissed', '', { initOnMounted: true });
</script>

<template>
    <ChatInputBar v-if="usage && state === 'reached'" class="bg-orange-700 text-white" data-testid="chat-usage">
        <span>{{ $t("You've used all :limit messages this month.", { limit: String(usage.limit) }) }}</span>
        <Link
            v-if="usage.upgrade_url"
            :href="usage.upgrade_url"
            class="font-medium underline underline-offset-2 hover:no-underline"
            data-testid="chat-upgrade"
        >
            {{ $t('Upgrade') }}
        </Link>
    </ChatInputBar>
    <ChatInputBar
        v-else-if="usage && state === 'counting' && dismissed !== month()"
        dismissible
        data-testid="chat-usage"
        @dismiss="dismissed = month()"
    >
        <span class="tabular-nums">
            {{ $t("You've used :used of :limit messages this month.", { used: String(usage.used), limit: String(usage.limit) }) }}
        </span>
        <Link
            v-if="usage.upgrade_url"
            :href="usage.upgrade_url"
            class="text-foreground font-medium underline underline-offset-2 hover:no-underline"
            data-testid="chat-upgrade"
        >
            {{ $t('Upgrade') }}
        </Link>
    </ChatInputBar>
</template>
