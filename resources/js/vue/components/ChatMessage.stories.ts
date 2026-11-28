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
        // The markdown renderer loads its parts on first use: under a full test run
        // that takes longer than findBy's one second.
        await expect(
            await canvas.findByRole('table', {}, { timeout: 5000 }),
        ).toBeVisible();
        await expect(canvas.getByRole('button', { name: 'Steps' })).toBeVisible();
    },
});

const sunset =
    'data:image/svg+xml;utf8,' +
    encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512"><rect width="512" height="512" fill="#1e293b"/><circle cx="256" cy="200" r="90" fill="#f59e0b"/></svg>');

/** A reply that generated an image: it shows inline, the prompt as its alt text. */
export const WithImage = meta.story({
    args: {
        message: {
            id: 'a2',
            role: 'assistant',
            parts: [
                {
                    type: 'tool-generate_image',
                    toolCallId: 'c1',
                    state: 'output-available',
                    input: { prompt: 'A sunset over a calm sea' },
                    output: JSON.stringify({ url: sunset, prompt: 'A sunset over a calm sea' }),
                },
                { type: 'text', state: 'done', text: 'Here is a sunset over a calm sea.' },
            ],
        },
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('img', { name: 'A sunset over a calm sea' })).toBeVisible();
    },
});
