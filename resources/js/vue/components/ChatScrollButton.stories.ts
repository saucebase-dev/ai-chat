import preview from '@/.storybook/preview';
import { expect, waitFor } from 'storybook/test';
import ChatScrollButton from './ChatScrollButton.vue';
import { MessageScroller, MessageScrollerContent, MessageScrollerItem, MessageScrollerProvider, MessageScrollerViewport } from './ui/message-scroller';

/**
 * The way to the end of the chat, over it while the end is out of view: dots while a reply
 * streams below, an arrow after. A new question takes the view to the end once.
 */
const meta = preview.meta({
    title: 'AiChat/ChatScrollButton',
    component: ChatScrollButton,
    args: { questions: 1 },
    decorators: [
        // Inline, not a class: Tailwind doesn't scan .ts files, and without a height nothing scrolls.
        () => ({
            components: { MessageScroller, MessageScrollerContent, MessageScrollerItem, MessageScrollerProvider, MessageScrollerViewport },
            template: `
                <div style="height: 20rem">
                    <MessageScrollerProvider default-scroll-position="start">
                        <MessageScroller class="border">
                            <MessageScrollerViewport>
                                <MessageScrollerContent class="p-4">
                                    <MessageScrollerItem v-for="n in 30" :key="n" :message-id="String(n)">Message {{ n }}</MessageScrollerItem>
                                </MessageScrollerContent>
                            </MessageScrollerViewport>
                            <story />
                        </MessageScroller>
                    </MessageScrollerProvider>
                </div>`,
        }),
    ],
});
export default meta;

/** A reply still coming below: dots. */
export const Streaming = meta.story({
    args: { busy: true },
    play: async ({ canvas }) => {
        const button = await canvas.findByRole('button', { name: 'Generating response' });
        // It scales and fades in.
        await waitFor(() => expect(button).toBeVisible());
    },
});

/** Done, the end out of view: an arrow that goes there. */
export const Done = meta.story({
    play: async ({ canvas, userEvent }) => {
        const button = await canvas.findByRole('button', { name: 'Scroll to the end' });
        await userEvent.click(button);
        await expect(await canvas.findByText('Message 30')).toBeVisible();
    },
});
