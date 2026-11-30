import preview from '@/.storybook/preview';
import { expect, fn } from 'storybook/test';
import { openArtifactKey } from './artifact';
import ChatCodeBlock from './ChatCodeBlock.vue';

const open = fn();
const long = Array.from({ length: 20 }, (_, n) => `const line${n + 1} = ${n + 1};`).join('\n');

/**
 * A fenced code block in a reply: highlighted as it streams, with Copy. One of 15 lines or
 * more also opens in the side panel, where the chat page provides one.
 */
const meta = preview.meta({
    title: 'AiChat/ChatCodeBlock',
    component: ChatCodeBlock,
    args: { node: { lang: 'php', value: "Route::get('/chat', [AiChatController::class, 'index']);" } },
    decorators: [
        () => ({
            provide: { [openArtifactKey as symbol]: open },
            template: '<div class="mx-auto max-w-3xl p-6"><story /></div>',
        }),
    ],
    beforeEach: () => open.mockClear(),
});
export default meta;

/** A short block: Copy only. */
export const Short = meta.story({
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('button', { name: 'Copy code' })).toBeVisible();
        await expect(canvas.queryByRole('button', { name: 'Open in panel' })).toBeNull();
    },
});

/** A long block: it opens in the side panel. */
export const Long = meta.story({
    args: { node: { lang: 'ts', value: long } },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Open in panel' }));
        await expect(open).toHaveBeenCalledWith(expect.objectContaining({ kind: 'code', language: 'ts' }));
    },
});

/** No language given: plain text. */
export const PlainText = meta.story({
    args: { node: { lang: null, value: 'Just some text in a fence.' } },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('text')).toBeVisible();
    },
});
