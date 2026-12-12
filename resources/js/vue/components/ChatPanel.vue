<script setup lang="ts">
import SidebarResizer from '@/components/SidebarResizer.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarProvider } from '@/components/ui/sidebar';
import { clampSidebarWidth } from '@/composables/useSidebarState';
import { StorageSerializers, useLocalStorage } from '@vueuse/core';
import { computed, ref } from 'vue';
import ChatSessions from './ChatSessions.vue';
import WebMcpMenuItem from './WebMcpMenuItem.vue';

/**
 * The chat's own sidebar (`ai-chat.sessions` = page): New chat, search and the chats, WebMCP
 * at the foot, beside the app sidebar. A sidebar of its own (a nested provider), so the list's
 * sidebar parts work as in the app's; resizable, its width kept apart from the app sidebar's.
 */
// Read once mounted, so a server-rendered page hydrates with the width it was rendered with.
const stored = useLocalStorage<number | null>('ai-chat:panel-width', null, { serializer: StorageSerializers.object, initOnMounted: true });
const width = computed<number | null>({
    get: () => (typeof stored.value === 'number' && Number.isFinite(stored.value) ? clampSidebarWidth(stored.value) : null),
    set: (px) => (stored.value = px),
});
const resizing = ref(false);
</script>

<template>
    <SidebarProvider
        class="relative min-h-0 w-auto flex-none"
        :class="{ 'cursor-col-resize select-none': resizing }"
        :style="width ? { '--sidebar-width': `${width}px` } : undefined"
        data-testid="chat-panel"
    >
        <Sidebar collapsible="none" class="bg-background h-full border-r">
            <SidebarContent>
                <ChatSessions />
            </SidebarContent>
            <SidebarFooter class="p-0">
                <WebMcpMenuItem />
            </SidebarFooter>
        </Sidebar>
        <!-- contained: on this panel's edge, measured from its left, not fixed to the window. -->
        <SidebarResizer v-model:width="width" v-model:resizing="resizing" :aria-label="$t('Resize chat list')" contained />
    </SidebarProvider>
</template>
