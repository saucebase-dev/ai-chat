import preview from '@/.storybook/preview';
import { expect, fn } from 'storybook/test';
import { ChatInput } from './ChatInput';
import { ChatUsageBar } from './ChatUsageBar';

const models = [
    { label: 'Demo: Reply', model: 'reply' },
    { label: 'Demo: Steps', model: 'steps' },
];
const reached = { used: 50, limit: 50, upgrade_url: '/pricing' };

/**
 * The message box: the text, the model picker (from two models), voice input where the
 * browser can listen, and Send, or Stop while a reply streams. Enter sends; Shift+Enter
 * starts a new line. Its `top` holds a bar above it, such as the month's usage.
 */
const meta = preview.meta({
    title: 'AiChat/ChatInput',
    component: ChatInput,
    args: {
        value: '',
        onValueChange: fn(),
        model: 'reply',
        onModelChange: fn(),
        models,
        onSend: fn(),
        onStop: fn(),
    },
    decorators: [
        (Story) => (
            <div className="mx-auto max-w-3xl p-6">
                <Story />
            </div>
        ),
    ],
});
export default meta;

/** Nothing typed: Send waits for words. */
export const Empty = meta.story({
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('button', { name: 'Send' }),
        ).toBeDisabled();
    },
});

/** Words in the box: Enter sends them. */
export const Typed = meta.story({
    args: { value: 'What plan am I on?' },
    play: async ({ canvas, args, userEvent }) => {
        await userEvent.click(canvas.getByRole('textbox', { name: 'Message' }));
        await userEvent.keyboard('{Enter}');
        await expect(args.onSend).toHaveBeenCalledOnce();
    },
});

/** A reply is streaming: Stop instead of Send. */
export const Busy = meta.story({
    args: { value: '', busy: true },
    play: async ({ canvas, args, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Stop' }));
        await expect(args.onStop).toHaveBeenCalledOnce();
    },
});

/** One model offered: no picker. */
export const OneModel = meta.story({
    args: { models: [models[0]] },
    play: async ({ canvas }) => {
        await expect(
            canvas.queryByRole('combobox', { name: 'Model' }),
        ).toBeNull();
    },
});

/** The month's messages used up: the bar above the box, and nothing can be sent. */
export const AtTheLimit = meta.story({
    args: {
        value: 'One more',
        usage: reached,
        top: <ChatUsageBar usage={reached} />,
    },
    play: async ({ canvas }) => {
        await expect(
            canvas.getByText("You've used all 50 messages this month."),
        ).toBeInTheDocument();
        await expect(
            canvas.getByRole('button', { name: 'Send' }),
        ).toBeDisabled();
    },
});
