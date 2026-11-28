import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import ChatSteps from './ChatSteps.vue';

const reasoning = { kind: 'reasoning', text: '**Reading the question**: the user wants their current plan.' } as const;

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
        steps: [reasoning, { kind: 'tool', name: 'about_my_account', state: 'done' }],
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
        steps: [reasoning, { kind: 'tool', name: 'web_search', state: 'running' }],
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('button', { name: 'Working…' })).toHaveAttribute('aria-expanded', 'true');
    },
});

/** A tool that failed. */
export const Failed = meta.story({
    args: {
        streaming: true,
        steps: [{ kind: 'tool', name: 'generate_image', state: 'failed' }],
    },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Could not create the image')).toBeVisible();
    },
});
