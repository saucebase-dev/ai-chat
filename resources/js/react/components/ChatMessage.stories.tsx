import preview from '@/.storybook/preview';
import type { UIMessage } from 'ai';
import { expect, fn } from 'storybook/test';
import code from '../../../demos/code.json';
import image from '../../../demos/image.json';
import reply from '../../../demos/reply.json';
import sources from '../../../demos/sources.json';
import steps from '../../../demos/steps.json';
import { ChatMessage } from './ChatMessage';

/** A demo's reply: the same files test mode streams. */
const answer = (demo: { messages: unknown[] }) =>
    demo.messages.at(-1) as UIMessage;

/**
 * One turn of the conversation: the user's question in a bubble, or the assistant's steps,
 * answer, images and sources, with Copy and (on the newest) Ask again.
 */
const meta = preview.meta({
    title: 'AiChat/ChatMessage',
    component: ChatMessage,
    args: { message: answer(reply), onRetry: fn() },
    decorators: [
        (Story) => (
            <div className="mx-auto max-w-3xl p-6">
                <Story />
            </div>
        ),
    ],
});
export default meta;

/** The user's question. */
export const Question = meta.story({
    args: {
        message: {
            id: 'q',
            role: 'user',
            parts: [{ type: 'text', text: 'What plan am I on?' }],
        },
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('What plan am I on?')).toBeVisible();
    },
});

/** A finished reply, the newest: Copy and Ask again. */
export const Reply = meta.story({
    args: { last: true },
    play: async ({ canvas, args, userEvent }) => {
        await expect(
            canvas.getByRole('button', { name: 'Copy reply' }),
        ).toBeVisible();
        await userEvent.click(
            canvas.getByRole('button', { name: 'Ask again' }),
        );
        await expect(args.onRetry).toHaveBeenCalledOnce();
    },
});

/** An older reply: no Ask again. */
export const Earlier = meta.story({
    play: async ({ canvas }) => {
        await expect(
            canvas.queryByRole('button', { name: 'Ask again' }),
        ).toBeNull();
    },
});

/** Sent, and nothing back yet: the line the thought will take over. */
export const Waiting = meta.story({
    args: {
        message: { id: 'pending', role: 'assistant', parts: [] },
        streaming: true,
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Thinking…')).toBeVisible();
        await expect(
            canvas.queryByRole('button', { name: 'Copy reply' }),
        ).toBeNull();
    },
});

/** Thoughts and tool calls before the answer, each closed until opened. */
export const WithSteps = meta.story({
    args: { message: answer(steps), last: true },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Looked up your account')).toBeVisible();
        await expect(canvas.getAllByText('Thought')).toHaveLength(2);
    },
});

/** Markdown with highlighted code blocks. */
export const WithCode = meta.story({
    args: { message: answer(code) },
    play: async ({ canvas, canvasElement }) => {
        await expect(
            canvas.getAllByRole('button', { name: 'Copy code' }).length,
        ).toBeGreaterThan(0);
        // Streamdown's `node` prop stays out of the HTML.
        await expect(canvasElement.querySelector('[node]')).toBeNull();
    },
});

/** A generated image, above the answer. */
export const WithImage = meta.story({
    args: { message: answer(image) },
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('img', { name: 'A sunset over a calm sea' }),
        ).toBeVisible();
    },
});

/** The links the answer cited, under it. */
export const WithSources = meta.story({
    args: { message: answer(sources) },
    play: async ({ canvas }) => {
        await expect(
            canvas.getAllByRole('link', { name: /laravel/ }),
        ).toHaveLength(3);
    },
});
