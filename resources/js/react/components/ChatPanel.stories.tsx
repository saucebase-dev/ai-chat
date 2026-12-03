import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import { sessions } from '../../lib/sessions.fixture';
import { ChatPanel } from './ChatPanel';

/**
 * The chat's own sidebar, when the list lives on the chat page (`ai-chat.sessions` = page):
 * New chat, search and the chats, WebMCP at its foot while a page offers tools. Its edge
 * drags; the width is kept apart from the app sidebar's.
 */
const meta = preview.meta({
    title: 'AiChat/ChatPanel',
    component: ChatPanel,
    parameters: {
        inertia: {
            chat: {
                sessions: { data: sessions, has_more: false },
                sessions_in: 'page',
            },
        },
    },
    decorators: [
        (Story) => (
            <div className="flex h-[36rem]">
                <Story />
                <div className="bg-background flex-1" data-testid="page" />
            </div>
        ),
    ],
    beforeEach: () => localStorage.removeItem('ai-chat:panel-width'),
});
export default meta;

/** The list at the default width, with its resize handle. */
export const Default = meta.story({
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('link', { name: 'New chat' }),
        ).toBeVisible();
        await expect(canvas.getByRole('separator')).toHaveAttribute(
            'aria-valuenow',
            '256',
        );
        // The page's colour, so it reads apart from the app sidebar beside it.
        const list = canvas
            .getByTestId('chat-panel')
            .querySelector('[data-slot="sidebar"]')!;
        await expect(getComputedStyle(list).backgroundColor).toBe(
            getComputedStyle(canvas.getByTestId('page')).backgroundColor,
        );
    },
});

/** The arrow keys widen it. */
export const Resized = meta.story({
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('separator'));
        await userEvent.keyboard('{ArrowRight}');
        await expect(
            Number(canvas.getByRole('separator').getAttribute('aria-valuenow')),
        ).toBeGreaterThan(256);
    },
});
