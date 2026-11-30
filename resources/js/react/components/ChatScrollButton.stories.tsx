import preview from '@/.storybook/preview';
import { expect, waitFor } from 'storybook/test';
import { ChatScrollButton } from './ChatScrollButton';
import {
    MessageScroller,
    MessageScrollerContent,
    MessageScrollerItem,
    MessageScrollerProvider,
    MessageScrollerViewport,
} from './ui/message-scroller';

const messages = Array.from({ length: 30 }, (_, n) => String(n + 1));

/**
 * The way to the end of the chat, over it while the end is out of view: dots while a reply
 * streams below, an arrow after. A new question takes the view to the end once.
 */
const meta = preview.meta({
    title: 'AiChat/ChatScrollButton',
    component: ChatScrollButton,
    args: { question: 'q1' },
    decorators: [
        (Story) => (
            <div className="h-80">
                <MessageScrollerProvider defaultScrollPosition="start">
                    <MessageScroller className="h-80 border">
                        <MessageScrollerViewport>
                            <MessageScrollerContent className="p-4">
                                {messages.map((n) => (
                                    <MessageScrollerItem key={n} messageId={n}>
                                        Message {n}
                                    </MessageScrollerItem>
                                ))}
                            </MessageScrollerContent>
                        </MessageScrollerViewport>
                        <Story />
                    </MessageScroller>
                </MessageScrollerProvider>
            </div>
        ),
    ],
});
export default meta;

/** A reply still coming below: dots. */
export const Streaming = meta.story({
    args: { busy: true },
    play: async ({ canvas }) => {
        const button = await canvas.findByRole('button', {
            name: 'Generating response',
        });
        // It scales and fades in.
        await waitFor(() => expect(button).toBeVisible());
    },
});

/** Done, the end out of view: an arrow that goes there. */
export const Done = meta.story({
    play: async ({ canvas, userEvent }) => {
        const button = await canvas.findByRole('button', {
            name: 'Scroll to the end',
        });
        await userEvent.click(button);
        await expect(await canvas.findByText('Message 30')).toBeVisible();
    },
});
