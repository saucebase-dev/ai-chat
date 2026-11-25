<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import IconChevronRight from '~icons/heroicons/chevron-right';
import IconHistory from '~icons/heroicons/clock';
import IconNewChat from '~icons/heroicons/pencil-square';

/**
 * New chat and the user's chats, in the app sidebar (core's
 * `dashboard::sidebar.content`), on every signed-in page.
 */
const page = usePage();
const { toggleSidebar } = useSidebar();

const sessions = computed(() => (page.props.chat as { sessions?: { id: string; title: string }[] } | undefined)?.sessions ?? []);

// From the URL, so the highlight is right on every page the sidebar renders on.
const currentId = computed(() => page.url.match(/^\/chat\/([^/?#]+)/)?.[1] ?? null);
</script>

<template>
    <SidebarGroup>
        <SidebarGroupContent>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton as-child :tooltip="$t('New chat')">
                        <Link :href="route('ai-chat.index')" data-testid="new-chat">
                            <IconNewChat />
                            <span>{{ $t('New chat') }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>

                <!-- Collapsed, the list is hidden and this opens the sidebar to it. -->
                <SidebarMenuItem class="hidden group-data-[collapsible=icon]:block">
                    <SidebarMenuButton :tooltip="$t('Chat history')" data-testid="chat-history" @click="toggleSidebar">
                        <IconHistory />
                        <span>{{ $t('Chat history') }}</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroupContent>
    </SidebarGroup>

    <!-- The sidebar's only scroll container: min-h-0 lets it take the leftover height and scroll. -->
    <Collapsible v-if="sessions.length" default-open class="group/chats flex min-h-0 flex-1 flex-col">
        <SidebarGroup class="flex min-h-0 flex-1 flex-col group-data-[collapsible=icon]:hidden" data-testid="chat-sessions">
            <SidebarGroupLabel as-child>
                <CollapsibleTrigger class="hover:bg-sidebar-accent flex w-full items-center rounded-md" data-testid="chat-sessions-toggle">
                    {{ $t('Chats') }}
                    <IconChevronRight class="ml-auto transition-transform duration-200 group-data-[state=open]/chats:rotate-90" />
                </CollapsibleTrigger>
            </SidebarGroupLabel>

            <CollapsibleContent class="min-h-0 flex-1 overflow-y-auto">
                <SidebarGroupContent>
                    <SidebarMenu>
                        <SidebarMenuItem v-for="session in sessions" :key="session.id">
                            <SidebarMenuButton as-child :is-active="session.id === currentId">
                                <Link :href="route('ai-chat.show', session.id)" :data-testid="`chat-session-${session.id}`">
                                    <span class="truncate">{{ session.title }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>
</template>
