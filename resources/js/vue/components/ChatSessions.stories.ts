import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import ChatSessions from './ChatSessions.vue';

const sessions = [
    { id: 'a1', title: 'Plan a product launch email' },
    { id: 'b2', title: 'Explain Laravel queues' },
    { id: 'c3', title: 'Pricing page copy ideas' },
];

/**
 * The signed-in user's chats, newest first, beside the conversation. The server
 * shares them as `chat.sessions` on chat pages. "New chat" opens a blank one.
 */
const meta = preview.meta({
    title: 'AiChat/ChatSessions',
    component: ChatSessions,
    decorators: [() => ({ template: '<div class="h-96 w-64 border"><story /></div>' })],
});
export default meta;

/** A few chats, the second one open. */
export const WithChats = meta.story({
    args: { sessions, activeId: 'b2' },
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('link', { name: 'Explain Laravel queues' })).toHaveAttribute('aria-current', 'page');
        await expect(canvas.getByRole('link', { name: 'New chat' })).toBeVisible();
    },
});

/** Before the first message: nothing to list yet. */
export const Empty = meta.story({
    args: { sessions: [] },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Your chats will show up here.')).toBeVisible();
    },
});
