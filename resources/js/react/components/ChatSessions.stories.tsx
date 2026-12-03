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
 * New chat, search and the user's chats in date groups, pinned ones first. A chat's
 * row shows Pin and a "…" menu (rename, delete) on hover or focus. It lives in a sidebar: the chat's own panel, or the app's.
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

/** A row's buttons: Pin, then More, each as tall as the row. They show on hover or focus. */
export const RowActions = meta.story({
    play: async ({ canvas }) => {
        const pin = canvas.getAllByRole('button', { name: 'Pin' })[0];
        const more = canvas.getAllByRole('button', { name: 'More' })[1];
        await expect(
            canvas.getByRole('button', { name: 'Unpin' }),
        ).toBeInTheDocument();
        await expect(getComputedStyle(pin).opacity).toBe('0');

        const row = canvas.getByRole('link', { name: 'Plan a trip to Lisbon' });
        row.focus();
        await expect(getComputedStyle(pin).opacity).toBe('1');
        await expect(getComputedStyle(more).opacity).toBe('1');

        const left = pin.getBoundingClientRect();
        const right = more.getBoundingClientRect();
        const { height } = row.getBoundingClientRect();
        await expect(height).toBeGreaterThanOrEqual(32);
        await expect([
            left.width,
            left.height,
            right.width,
            right.height,
        ]).toEqual([height, height, height, height]);
        await expect(left.right).toBeLessThanOrEqual(right.left);
        await expect(left.top).toBe(right.top);
    },
});

/** A chat's menu: Rename, Delete. */
export const ChatMenu = meta.story({
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(
            canvas.getAllByRole('button', { name: 'More' })[1],
        );
        // The menu renders outside the story, in a portal.
        const menu = await screen.findByRole('menu');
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
