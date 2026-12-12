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
    SidebarInput,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, ref, watch } from 'vue';
import IconChevronRight from '~icons/heroicons/chevron-right';
import IconHistory from '~icons/heroicons/clock';
import IconMore from '~icons/heroicons/ellipsis-horizontal';
import IconRename from '~icons/heroicons/pencil';
import IconPin from '~icons/lucide/pin';
import IconUnpin from '~icons/lucide/pin-off';
import IconNewChat from '~icons/heroicons/pencil-square';
import IconDelete from '~icons/heroicons/trash';
import { groupSessions, type Session, type SessionList } from '../../lib/sessions';

/**
 * New chat, search and the user's chats: in the app sidebar (core's
 * `dashboard::sidebar.content`) when `ai-chat.sessions` is `sidebar`, in the chat's
 * own panel (ChatPanel) when it is `page`.
 */
const page = usePage();
const { toggleSidebar, state, isMobile } = useSidebar();
// A tooltip only where it can show (collapsed to icons): a hidden one still opens on focus and
// takes the first Escape, so in the phone sheet Escape closed an invisible tooltip, not the sheet.
const newChatTooltip = computed(() => (state.value === 'collapsed' && !isMobile.value ? trans('New chat') : undefined));

const list = computed(() => (page.props.chat as { sessions?: SessionList } | undefined)?.sessions);
const sessions = computed(() => list.value?.data ?? []);
// Searched on the server, by title: the list holds only the newest chats.
const query = ref('');
const found = ref<Session[] | null>(null);

async function search(text: string): Promise<void> {
    const q = text.trim();

    if (!q) {
        found.value = null;

        return;
    }

    try {
        const response = await fetch(route('ai-chat.sessions.search', { q }), { headers: { Accept: 'application/json' } });

        // A later keystroke may have answered first.
        if (response.ok && query.value.trim() === q) {
            found.value = ((await response.json()) as { data: Session[] }).data;
        }
    } catch {
        // Offline: the results stay as they were, and the next keystroke tries again.
    }
}

watchDebounced(query, search, { debounce: 250 });
// A rename, pin or delete reloads the list: the results follow it.
watch(list, () => found.value !== null && search(query.value));

const groups = computed(() =>
    found.value === null ? groupSessions(sessions.value) : found.value.length ? [{ label: 'Search results', sessions: found.value }] : [],
);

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

function togglePin(session: Session): void {
    router.patch(
        route('ai-chat.update', session.id),
        { pinned: !session.pinned_at },
        { only: ['chat'], preserveScroll: true, preserveState: true },
    );
}

// The server lists a page more from now on, so every later reload keeps them.
const loadingMore = ref(false);

function showMore(): void {
    router.post(
        route('ai-chat.sessions.more'),
        {},
        {
            only: ['chat'],
            preserveScroll: true,
            preserveState: true,
            onStart: () => (loadingMore.value = true),
            onFinish: () => (loadingMore.value = false),
        },
    );
}

// A row's buttons, as tall as the row: the 20px default is under the 24px minimum target (WCAG 2.5.8).
// No larger touch area around them (after:), as side by side they would overlap.
const rowAction = 'top-0 right-0 w-8 after:hidden peer-data-[size=default]/menu-button:top-0';
// Room for both buttons, only while they show.
const rowTitle =
    'pr-17! md:pr-2! md:group-focus-within/menu-item:pr-17! md:group-hover/menu-item:pr-17! md:group-has-[[aria-expanded=true]]/menu-item:pr-17!';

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
                    <SidebarMenuButton as-child :tooltip="newChatTooltip">
                        <Link :href="route('ai-chat.index')" data-testid="new-chat">
                            <IconNewChat />
                            <span>{{ $t('New chat') }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>

                <SidebarMenuItem v-if="sessions.length" class="group-data-[collapsible=icon]:hidden">
                    <SidebarInput
                        v-model="query"
                        type="search"
                        :placeholder="$t('Search chats')"
                        :aria-label="$t('Search chats')"
                        data-testid="chat-search"
                        @keydown.escape="query = ''"
                    />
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
                                <SidebarMenuButton as-child :is-active="session.id === currentId" :class="rowTitle">
                                    <Link :href="route('ai-chat.show', session.id)" :data-testid="`chat-session-${session.id}`">
                                        <span class="truncate">{{ session.title }}</span>
                                    </Link>
                                </SidebarMenuButton>
                                <SidebarMenuAction
                                    show-on-hover
                                    :class="[rowAction, 'right-8']"
                                    :aria-label="session.pinned_at ? $t('Unpin') : $t('Pin')"
                                    :data-testid="`chat-pin-${session.id}`"
                                    @click="togglePin(session)"
                                >
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <span class="flex size-full items-center justify-center">
                                                <component :is="session.pinned_at ? IconUnpin : IconPin" class="size-4" />
                                            </span>
                                        </TooltipTrigger>
                                        <TooltipContent side="top">{{ session.pinned_at ? $t('Unpin') : $t('Pin') }}</TooltipContent>
                                    </Tooltip>
                                </SidebarMenuAction>
                                <DropdownMenu>
                                    <!-- The tooltip's trigger fills the button rather than wrapping it: reka's poppers
                                         find their root by inject, so a menu trigger inside a tooltip anchors the
                                         tooltip and the menu opens off-screen. -->
                                    <DropdownMenuTrigger as-child>
                                        <SidebarMenuAction
                                            show-on-hover
                                            :class="rowAction"
                                            :aria-label="$t('More')"
                                            :data-testid="`chat-options-${session.id}`"
                                        >
                                            <Tooltip>
                                                <TooltipTrigger as-child>
                                                    <span class="flex size-full items-center justify-center"><IconMore class="size-5" /></span>
                                                </TooltipTrigger>
                                                <TooltipContent side="right">{{ $t('More') }}</TooltipContent>
                                            </Tooltip>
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

                <p
                    v-if="found !== null && !found.length"
                    class="text-sidebar-foreground/70 px-2 py-2 text-sm"
                    data-testid="chat-search-empty"
                >
                    {{ $t('No chats found') }}
                </p>

                <SidebarMenu v-if="found === null && list?.has_more">
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            class="text-sidebar-foreground/70"
                            :disabled="loadingMore"
                            data-testid="chat-sessions-more"
                            @click="showMore"
                        >
                            <span>{{ $t('Show more') }}</span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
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
