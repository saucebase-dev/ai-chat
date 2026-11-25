import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import ChatMessage from './ChatMessage.vue';

/**
 * One turn of the chat. The user's message is a plain bubble on the right; the
 * assistant's answer renders Markdown, under the steps it took to get there.
 */
const meta = preview.meta({
    title: 'AiChat/ChatMessage',
    component: ChatMessage,
    decorators: [() => ({ template: '<div class="max-w-2xl"><story /></div>' })],
});
export default meta;

/** What the user typed, line breaks kept. */
export const User = meta.story({
    args: { message: { id: 'u1', role: 'user', parts: [{ type: 'text', text: 'What plan am I on?\nAnd how many messages are left?' }] } },
    play: async ({ canvas }) => {
        await expect(canvas.getByTestId('chat-message-user')).toHaveTextContent('What plan am I on?');
    },
});

/** An answer with a list, a table and code. */
export const Assistant = meta.story({
    args: {
        message: {
            id: 'a1',
            role: 'assistant',
            parts: [
                { type: 'reasoning', text: 'Looking up the account.', state: 'done' },
                {
                    type: 'text',
                    state: 'done',
                    text: "You're on **Pro**.\n\n| Plan | Messages |\n| --- | --- |\n| Free | 50 |\n| Pro | 2,000 |\n\n```php\necho 'hi';\n```",
                },
            ],
        },
    },
    play: async ({ canvas }) => {
        await expect(await canvas.findByRole('table')).toBeVisible();
        await expect(canvas.getByRole('button', { name: 'Steps' })).toBeVisible();
    },
});
