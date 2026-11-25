import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import ChatSteps from './ChatSteps.vue';

const reasoning = { type: 'reasoning', text: '**Reading the question**: the user wants their current plan.', state: 'done' } as const;

/**
 * What the assistant did before it answered: its reasoning and each tool it
 * called, in order. Open while the reply streams, folded once it's done.
 */
const meta = preview.meta({
    title: 'AiChat/ChatSteps',
    component: ChatSteps,
});
export default meta;

/** A finished reply: folded, the trigger opens it. */
export const Done = meta.story({
    args: {
        parts: [reasoning, { type: 'tool-about_my_account', toolCallId: 'c1', state: 'output-available', input: {}, output: '{}' }],
    },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Steps' }));
        await expect(canvas.getByText(/Reading the question/)).toBeVisible();
    },
});

/** Still streaming: open, the running tool spins. */
export const Streaming = meta.story({
    args: {
        streaming: true,
        parts: [reasoning, { type: 'tool-web_search', toolCallId: 'c2', state: 'input-available', input: {} }],
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('button', { name: 'Working…' })).toHaveAttribute('aria-expanded', 'true');
    },
});

/** A tool that failed. */
export const Failed = meta.story({
    args: {
        streaming: true,
        parts: [{ type: 'tool-generate_image', toolCallId: 'c3', state: 'output-error', input: {}, errorText: 'Unavailable' }],
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('generate image')).toBeVisible();
    },
});
