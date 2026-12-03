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
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import { useT } from '@saucebase/react/i18n';
import { useCallback, useEffect, useRef, useState } from 'react';
import IconChevronRight from '~icons/heroicons/chevron-right';
import IconHistory from '~icons/heroicons/clock';
import IconMore from '~icons/heroicons/ellipsis-horizontal';
import IconRename from '~icons/heroicons/pencil';
import IconNewChat from '~icons/heroicons/pencil-square';
import IconDelete from '~icons/heroicons/trash';
import IconPin from '~icons/lucide/pin';
import IconUnpin from '~icons/lucide/pin-off';
import {
    groupSessions,
    type Session,
    type SessionList,
} from '../../lib/sessions';

// A row's buttons, as tall as the row: the 20px default is under the 24px minimum target (WCAG 2.5.8).
// No larger touch area around them (after:), as side by side they would overlap.
const rowAction =
    'top-0 right-0 w-8 after:hidden peer-data-[size=default]/menu-button:top-0';
// Room for both buttons, only while they show.
const rowTitle =
    'pr-17! md:pr-2! md:group-focus-within/menu-item:pr-17! md:group-hover/menu-item:pr-17! md:group-has-[[aria-expanded=true]]/menu-item:pr-17!';

const update = { only: ['chat'], preserveScroll: true, preserveState: true };

/**
 * New chat, search and the user's chats: in the app sidebar (core's
 * `dashboard::sidebar.content`) when `ai-chat.sessions` is `sidebar`, in the chat's own
 * panel (ChatPanel) when it is `page`.
 */
export function ChatSessions() {
    const t = useT();
    const page = usePage();
    const { toggleSidebar } = useSidebar();

    const list = (page.props.chat as { sessions?: SessionList } | undefined)
        ?.sessions;
    const sessions = list?.data ?? [];

    // Searched on the server, by title: the list holds only the newest chats.
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<Session[] | null>(null);
    const latestQuery = useRef(query);
    latestQuery.current = query;

    const search = useCallback(async (text: string) => {
        const q = text.trim();

        if (!q) {
            setFound(null);

            return;
        }

        try {
            const response = await fetch(
                route('ai-chat.sessions.search', { q }),
                {
                    headers: { Accept: 'application/json' },
                },
            );

            // A later keystroke may have answered first.
            if (response.ok && latestQuery.current.trim() === q) {
                setFound(((await response.json()) as { data: Session[] }).data);
            }
        } catch {
            // Offline: the results stay as they were, and the next keystroke tries again.
        }
    }, []);

    useEffect(() => {
        const timer = setTimeout(() => search(query), 250);

        return () => clearTimeout(timer);
    }, [query, search]);

    // A rename, pin or delete reloads the list: the results follow it.
    const searching = useRef(false);
    searching.current = found !== null;
    useEffect(() => {
        if (searching.current) {
            search(latestQuery.current);
        }
    }, [list, search]);

    const results = found?.length
        ? [{ label: 'Search results', sessions: found }]
        : [];
    const groups = found === null ? groupSessions(sessions) : results;

    // From the URL, so the highlight is right on every page the sidebar renders on.
    const currentId = page.url.match(/^\/chat\/([^/?#]+)/)?.[1] ?? null;

    // Rename in place: Enter or leaving the field saves, Escape cancels.
    const [renaming, setRenaming] = useState<string | null>(null);
    const [draft, setDraft] = useState('');

    // The menu hands focus back to its trigger as it closes, which would blur (and so save) the
    // field just opened: on that close, the field takes it instead.
    function focusRename(event: Event): void {
        const field = document.querySelector<HTMLInputElement>(
            'input[data-testid^="chat-rename-"]',
        );

        if (field) {
            event.preventDefault();
            field.select();
        }
    }

    function saveRename(session: Session): void {
        const title = draft.trim();
        setRenaming(null);

        if (title && title !== session.title) {
            router.patch(
                route('ai-chat.update', session.id),
                { title },
                update,
            );
        }
    }

    function togglePin(session: Session): void {
        router.patch(
            route('ai-chat.update', session.id),
            { pinned: !session.pinned_at },
            update,
        );
    }

    // The server lists a page more from now on, so every later reload keeps them.
    const [loadingMore, setLoadingMore] = useState(false);

    function showMore(): void {
        router.post(
            route('ai-chat.sessions.more'),
            {},
            {
                ...update,
                onStart: () => setLoadingMore(true),
                onFinish: () => setLoadingMore(false),
            },
        );
    }

    const [deleting, setDeleting] = useState<Session | null>(null);

    function confirmDelete(): void {
        if (deleting) {
            // The server stays on the open chat, or moves to a new one when that was the one deleted.
            router.delete(route('ai-chat.destroy', deleting.id), {
                preserveScroll: true,
            });
            setDeleting(null);
        }
    }

    return (
        <>
            <SidebarGroup>
                <SidebarGroupContent>
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton asChild tooltip={t('New chat')}>
                                <Link
                                    href={route('ai-chat.index')}
                                    data-testid="new-chat"
                                >
                                    <IconNewChat />
                                    <span>{t('New chat')}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>

                        {sessions.length > 0 && (
                            <SidebarMenuItem className="group-data-[collapsible=icon]:hidden">
                                <SidebarInput
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    type="search"
                                    placeholder={t('Search chats')}
                                    aria-label={t('Search chats')}
                                    data-testid="chat-search"
                                    onKeyDown={(event) =>
                                        event.key === 'Escape' && setQuery('')
                                    }
                                />
                            </SidebarMenuItem>
                        )}

                        {/* Collapsed, the list is hidden and this opens the sidebar to it. */}
                        <SidebarMenuItem className="hidden group-data-[collapsible=icon]:block">
                            <SidebarMenuButton
                                tooltip={t('Chat history')}
                                data-testid="chat-history"
                                onClick={toggleSidebar}
                            >
                                <IconHistory />
                                <span>{t('Chat history')}</span>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>

            {/* The sidebar's only scroll container: min-h-0 lets it take the leftover height and scroll. */}
            {sessions.length > 0 && (
                <Collapsible
                    defaultOpen
                    className="group/chats flex min-h-0 flex-1 flex-col"
                >
                    <SidebarGroup
                        className="flex min-h-0 flex-1 flex-col group-data-[collapsible=icon]:hidden"
                        data-testid="chat-sessions"
                    >
                        <SidebarGroupLabel asChild>
                            <CollapsibleTrigger
                                className="hover:bg-sidebar-accent flex w-full items-center rounded-md"
                                data-testid="chat-sessions-toggle"
                            >
                                {t('Chats')}
                                <IconChevronRight className="ml-auto transition-transform duration-200 group-data-[state=open]/chats:rotate-90" />
                            </CollapsibleTrigger>
                        </SidebarGroupLabel>

                        <CollapsibleContent className="min-h-0 flex-1 overflow-y-auto">
                            {groups.map((group) => (
                                <SidebarGroupContent
                                    key={group.label}
                                    className="mb-2"
                                >
                                    <p className="text-sidebar-foreground/60 px-2 pt-2 pb-1 text-xs font-medium">
                                        {t(group.label)}
                                    </p>
                                    <SidebarMenu>
                                        {group.sessions.map((session) => (
                                            <SidebarMenuItem key={session.id}>
                                                {renaming === session.id ? (
                                                    <input
                                                        value={draft}
                                                        onChange={(event) =>
                                                            setDraft(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        maxLength={100}
                                                        aria-label={t(
                                                            'Chat name',
                                                        )}
                                                        className="bg-background ring-sidebar-ring h-8 w-full rounded-md px-2 text-sm outline-hidden focus-visible:ring-2"
                                                        data-testid={`chat-rename-${session.id}`}
                                                        onKeyDown={(event) => {
                                                            if (
                                                                event.key ===
                                                                'Enter'
                                                            ) {
                                                                event.preventDefault();
                                                                saveRename(
                                                                    session,
                                                                );
                                                            } else if (
                                                                event.key ===
                                                                'Escape'
                                                            ) {
                                                                event.preventDefault();
                                                                setRenaming(
                                                                    null,
                                                                );
                                                            }
                                                        }}
                                                        onBlur={() =>
                                                            saveRename(session)
                                                        }
                                                    />
                                                ) : (
                                                    <>
                                                        <SidebarMenuButton
                                                            asChild
                                                            isActive={
                                                                session.id ===
                                                                currentId
                                                            }
                                                            className={rowTitle}
                                                        >
                                                            <Link
                                                                href={route(
                                                                    'ai-chat.show',
                                                                    session.id,
                                                                )}
                                                                data-testid={`chat-session-${session.id}`}
                                                            >
                                                                <span className="truncate">
                                                                    {
                                                                        session.title
                                                                    }
                                                                </span>
                                                            </Link>
                                                        </SidebarMenuButton>
                                                        <SidebarMenuAction
                                                            showOnHover
                                                            className={cn(
                                                                rowAction,
                                                                'right-8',
                                                            )}
                                                            aria-label={
                                                                session.pinned_at
                                                                    ? t('Unpin')
                                                                    : t('Pin')
                                                            }
                                                            data-testid={`chat-pin-${session.id}`}
                                                            onClick={() =>
                                                                togglePin(
                                                                    session,
                                                                )
                                                            }
                                                        >
                                                            <Tooltip>
                                                                <TooltipTrigger
                                                                    asChild
                                                                >
                                                                    <span className="flex size-full items-center justify-center">
                                                                        {session.pinned_at ? (
                                                                            <IconUnpin className="size-4" />
                                                                        ) : (
                                                                            <IconPin className="size-4" />
                                                                        )}
                                                                    </span>
                                                                </TooltipTrigger>
                                                                <TooltipContent side="top">
                                                                    {session.pinned_at
                                                                        ? t(
                                                                              'Unpin',
                                                                          )
                                                                        : t(
                                                                              'Pin',
                                                                          )}
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        </SidebarMenuAction>
                                                        <DropdownMenu>
                                                            {/* The tooltip's trigger fills the button rather than wrapping
                                                                it, as in the Vue version: a menu trigger wrapped in a
                                                                tooltip anchors to the tooltip. */}
                                                            <DropdownMenuTrigger
                                                                asChild
                                                            >
                                                                <SidebarMenuAction
                                                                    showOnHover
                                                                    className={
                                                                        rowAction
                                                                    }
                                                                    aria-label={t(
                                                                        'More',
                                                                    )}
                                                                    data-testid={`chat-options-${session.id}`}
                                                                >
                                                                    <Tooltip>
                                                                        <TooltipTrigger
                                                                            asChild
                                                                        >
                                                                            <span className="flex size-full items-center justify-center">
                                                                                <IconMore className="size-5" />
                                                                            </span>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent side="right">
                                                                            {t(
                                                                                'More',
                                                                            )}
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                </SidebarMenuAction>
                                                            </DropdownMenuTrigger>
                                                            <DropdownMenuContent
                                                                side="right"
                                                                align="start"
                                                                onCloseAutoFocus={
                                                                    focusRename
                                                                }
                                                            >
                                                                <DropdownMenuItem
                                                                    data-testid="chat-rename"
                                                                    onSelect={() => {
                                                                        setDraft(
                                                                            session.title,
                                                                        );
                                                                        setRenaming(
                                                                            session.id,
                                                                        );
                                                                    }}
                                                                >
                                                                    <IconRename />
                                                                    {t(
                                                                        'Rename',
                                                                    )}
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    variant="destructive"
                                                                    data-testid="chat-delete"
                                                                    onSelect={() =>
                                                                        setDeleting(
                                                                            session,
                                                                        )
                                                                    }
                                                                >
                                                                    <IconDelete />
                                                                    {t(
                                                                        'Delete',
                                                                    )}
                                                                </DropdownMenuItem>
                                                            </DropdownMenuContent>
                                                        </DropdownMenu>
                                                    </>
                                                )}
                                            </SidebarMenuItem>
                                        ))}
                                    </SidebarMenu>
                                </SidebarGroupContent>
                            ))}

                            {found !== null && !found.length && (
                                <p
                                    className="text-sidebar-foreground/70 px-2 py-2 text-sm"
                                    data-testid="chat-search-empty"
                                >
                                    {t('No chats found')}
                                </p>
                            )}

                            {found === null && list?.has_more && (
                                <SidebarMenu>
                                    <SidebarMenuItem>
                                        <SidebarMenuButton
                                            className="text-sidebar-foreground/70"
                                            disabled={loadingMore}
                                            data-testid="chat-sessions-more"
                                            onClick={showMore}
                                        >
                                            <span>{t('Show more')}</span>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                </SidebarMenu>
                            )}
                        </CollapsibleContent>
                    </SidebarGroup>
                </Collapsible>
            )}

            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{t('Delete chat?')}</AlertDialogTitle>
                        <AlertDialogDescription>
                            {t(
                                '“:title” and its messages will be deleted. This can’t be undone.',
                                {
                                    title: deleting?.title ?? '',
                                },
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                        <Button
                            variant="destructive"
                            data-testid="chat-delete-confirm"
                            onClick={confirmDelete}
                        >
                            {t('Delete')}
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
