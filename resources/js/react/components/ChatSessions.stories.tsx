import preview from '@/.storybook/preview';
import {
    Sidebar,
    SidebarContent,
    SidebarProvider,
} from '@/components/ui/sidebar';
import { expect, screen } from 'storybook/test';
import { sessions } from '../../lib/sessions.fixture';
import { ChatSessions } from './ChatSessions';

/**
 * New chat, search and the user's chats in date groups, pinned ones first. Each chat's "…"
 * menu pins, renames or deletes it. It lives in a sidebar: the chat's own panel, or the app's.
 * Search asks the server, so these stories leave it empty.
 */
const meta = preview.meta({
    title: 'AiChat/ChatSessions',
    component: ChatSessions,
    parameters: {
        inertia: {
            chat: {
                sessions: { data: sessions, has_more: false },
                sessions_in: 'page',
            },
        },
        docs: { story: { inline: false } },
    },
    decorators: [
        (Story) => (
            <SidebarProvider className="min-h-[36rem]">
                <Sidebar collapsible="none" className="border-r">
                    <SidebarContent>
                        <Story />
                    </SidebarContent>
                </Sidebar>
            </SidebarProvider>
        ),
    ],
});
export default meta;

/** The chats by date, the pinned one first. */
export const Listed = meta.story({
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('link', { name: 'New chat' }),
        ).toBeVisible();
        await expect(
            canvas.getByRole('searchbox', { name: 'Search chats' }),
        ).toBeVisible();
        await expect(canvas.getByText('Pinned')).toBeVisible();
        await expect(canvas.getByText('Today')).toBeVisible();
        await expect(
            canvas.getByRole('link', { name: 'Plan a trip to Lisbon' }),
        ).toBeVisible();
    },
});

/** A chat's menu: Pin, Rename, Delete. */
export const ChatMenu = meta.story({
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(
            canvas.getAllByRole('button', { name: 'More' })[1],
        );
        // The menu renders outside the story, in a portal.
        const menu = await screen.findByRole('menu');
        await expect(menu).toHaveTextContent('Pin');
        await expect(menu).toHaveTextContent('Rename');
        await expect(menu).toHaveTextContent('Delete');
    },
});

/** More than the newest 50: Show more. */
export const WithMore = meta.story({
    parameters: {
        inertia: {
            chat: {
                sessions: { data: sessions, has_more: true },
                sessions_in: 'page',
            },
        },
    },
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('button', { name: 'Show more' }),
        ).toBeVisible();
    },
});

/** No chats yet: New chat only. */
export const NoChats = meta.story({
    parameters: {
        inertia: {
            chat: {
                sessions: { data: [], has_more: false },
                sessions_in: 'page',
            },
        },
    },
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('link', { name: 'New chat' }),
        ).toBeVisible();
        await expect(canvas.queryByRole('searchbox')).toBeNull();
    },
});
