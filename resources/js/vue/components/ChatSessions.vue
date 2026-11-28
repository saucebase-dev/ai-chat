<script setup lang="ts">
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import IconChevronRight from '~icons/heroicons/chevron-right';
import IconHistory from '~icons/heroicons/clock';
import IconMore from '~icons/heroicons/ellipsis-horizontal';
import IconRename from '~icons/heroicons/pencil';
import IconNewChat from '~icons/heroicons/pencil-square';
import IconDelete from '~icons/heroicons/trash';
import { groupSessions, type Session } from '../../lib/sessions';

/**
 * New chat and the user's chats, in the app sidebar (core's
 * `dashboard::sidebar.content`), on every signed-in page.
 */
const page = usePage();
const { toggleSidebar } = useSidebar();

const sessions = computed(() => (page.props.chat as { sessions?: Session[] } | undefined)?.sessions ?? []);
const groups = computed(() => groupSessions(sessions.value));

// From the URL, so the highlight is right on every page the sidebar renders on.
const currentId = computed(() => page.url.match(/^\/chat\/([^/?#]+)/)?.[1] ?? null);

// Rename in place: Enter or leaving the field saves, Escape cancels.
const renaming = ref<string | null>(null);
const draft = ref('');

async function startRename(session: Session): Promise<void> {
    draft.value = session.title;
    renaming.value = session.id;
    await nextTick();
    document.querySelector<HTMLInputElement>(`[data-testid="chat-rename-${session.id}"]`)?.select();
}

function saveRename(session: Session): void {
    const title = draft.value.trim();
    renaming.value = null;

    if (title && title !== session.title) {
        router.patch(route('ai-chat.update', session.id), { title }, { only: ['chat'], preserveScroll: true, preserveState: true });
    }
}

const deleting = ref<Session | null>(null);

function confirmDelete(): void {
    if (deleting.value) {
        // The server stays on the open chat, or moves to a new one when that was the one deleted.
        router.delete(route('ai-chat.destroy', deleting.value.id), { preserveScroll: true });
        deleting.value = null;
    }
}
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
                <SidebarGroupContent v-for="group in groups" :key="group.label" class="mb-2">
                    <p class="text-sidebar-foreground/60 px-2 pt-2 pb-1 text-xs font-medium">{{ $t(group.label) }}</p>
                    <SidebarMenu>
                        <SidebarMenuItem v-for="session in group.sessions" :key="session.id">
                            <input
                                v-if="renaming === session.id"
                                v-model="draft"
                                maxlength="100"
                                :aria-label="$t('Chat name')"
                                class="bg-background ring-sidebar-ring h-8 w-full rounded-md px-2 text-sm outline-hidden focus-visible:ring-2"
                                :data-testid="`chat-rename-${session.id}`"
                                @keydown.enter.prevent="saveRename(session)"
                                @keydown.escape.prevent="renaming = null"
                                @blur="renaming === session.id && saveRename(session)"
                            />
                            <template v-else>
                                <SidebarMenuButton as-child :is-active="session.id === currentId">
                                    <Link :href="route('ai-chat.show', session.id)" :data-testid="`chat-session-${session.id}`">
                                        <span class="truncate">{{ session.title }}</span>
                                    </Link>
                                </SidebarMenuButton>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <SidebarMenuAction
                                            show-on-hover
                                            :aria-label="$t('Chat options')"
                                            :data-testid="`chat-options-${session.id}`"
                                        >
                                            <IconMore />
                                        </SidebarMenuAction>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent side="right" align="start">
                                        <DropdownMenuItem data-testid="chat-rename" @select="startRename(session)">
                                            <IconRename />
                                            {{ $t('Rename') }}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem variant="destructive" data-testid="chat-delete" @select="deleting = session">
                                            <IconDelete />
                                            {{ $t('Delete') }}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </template>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>

    <AlertDialog :open="deleting !== null" @update:open="(open) => !open && (deleting = null)">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>{{ $t('Delete chat?') }}</AlertDialogTitle>
                <AlertDialogDescription>
                    {{ $t('“:title” and its messages will be deleted. This can’t be undone.', { title: deleting?.title ?? '' }) }}
                </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>{{ $t('Cancel') }}</AlertDialogCancel>
                <Button variant="destructive" data-testid="chat-delete-confirm" @click="confirmDelete">
                    {{ $t('Delete') }}
                </Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
