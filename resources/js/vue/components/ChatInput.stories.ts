import preview from '@/.storybook/preview';
import { expect, fn } from 'storybook/test';
import ChatInput from './ChatInput.vue';
import ChatUsageBar from './ChatUsageBar.vue';

const models = [
    { label: 'Demo: Reply', model: 'reply' },
    { label: 'Demo: Steps', model: 'steps' },
];

/**
 * The message box: the text, the model picker (from two models), voice input where the
 * browser can listen, and Send, or Stop while a reply streams. Enter sends; Shift+Enter
 * starts a new line. Its `top` slot holds a bar above it, such as the month's usage.
 */
const meta = preview.meta({
    title: 'AiChat/ChatInput',
    component: ChatInput,
    args: { modelValue: '', model: 'reply', models, onSend: fn(), onStop: fn() },
    decorators: [() => ({ template: '<div class="mx-auto max-w-3xl p-6"><story /></div>' })],
});
export default meta;

/** Nothing typed: Send waits for words. */
export const Empty = meta.story({
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('button', { name: 'Send' })).toBeDisabled();
    },
});

/** Words in the box: Enter sends them. */
export const Typed = meta.story({
    args: { modelValue: 'What plan am I on?' },
    play: async ({ canvas, args, userEvent }) => {
        await userEvent.click(canvas.getByRole('textbox', { name: 'Message' }));
        await userEvent.keyboard('{Enter}');
        await expect(args.onSend).toHaveBeenCalledOnce();
    },
});

/** A reply is streaming: Stop instead of Send. */
export const Busy = meta.story({
    args: { modelValue: '', busy: true },
    play: async ({ canvas, args, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Stop' }));
        await expect(args.onStop).toHaveBeenCalledOnce();
    },
});

/** One model offered: no picker. */
export const OneModel = meta.story({
    args: { models: [models[0]] },
    play: async ({ canvas }) => {
        await expect(canvas.queryByRole('combobox', { name: 'Model' })).toBeNull();
    },
});

/** The month's messages used up: the bar above the box, and nothing can be sent. */
export const AtTheLimit = meta.story({
    args: { modelValue: 'One more', usage: { used: 50, limit: 50, upgrade_url: '/pricing' } },
    render: (args) => ({
        components: { ChatInput, ChatUsageBar },
        setup: () => ({ args }),
        template: '<ChatInput v-bind="args"><template #top><ChatUsageBar :usage="args.usage" /></template></ChatInput>',
    }),
    play: async ({ canvas }) => {
        await expect(canvas.getByText("You've used all 50 messages this month.")).toBeInTheDocument();
        await expect(canvas.getByRole('button', { name: 'Send' })).toBeDisabled();
    },
});
