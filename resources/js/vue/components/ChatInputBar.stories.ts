import preview from '@/.storybook/preview';
import { expect, fn } from 'storybook/test';
import ChatInputBar from './ChatInputBar.vue';

/**
 * A strip above the message box, tucked behind its top edge: a notice, a mode, a shortcut.
 * Its content is the slot; its colours come in through `class`.
 */
const meta = preview.meta({
    title: 'AiChat/ChatInputBar',
    component: ChatInputBar,
    args: { onDismiss: fn() },
    render: (args) => ({
        components: { ChatInputBar },
        setup: () => ({ args }),
        template: '<ChatInputBar v-bind="args">Image generation is in preview this week.</ChatInputBar>',
    }),
    decorators: [() => ({ template: '<div class="mx-auto max-w-3xl p-6"><story /></div>' })],
});
export default meta;

/** A notice. */
export const Notice = meta.story({
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('status')).toHaveTextContent('Image generation is in preview this week.');
        await expect(canvas.queryByRole('button', { name: 'Dismiss' })).toBeNull();
    },
});

/** One the reader can put away: the page decides whether it comes back. */
export const Dismissible = meta.story({
    args: { dismissible: true },
    play: async ({ canvas, args, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Dismiss' }));
        await expect(args.onDismiss).toHaveBeenCalledOnce();
    },
});

/** Colours of its own. */
export const Coloured = meta.story({
    args: { class: 'bg-orange-700 text-white' },
});
