import preview from '@/.storybook/preview';
import { expect, fn } from 'storybook/test';
import demo from '../../../demos/image.json';
import { imagesIn } from '../../lib/tools';
import { ChatArtifact } from './ChatArtifact';

const [image] = imagesIn(
    demo.messages.at(-1)!.parts as Parameters<typeof imagesIn>[0],
);
const code = Array.from({ length: 30 }, (_, n) => `echo 'Line ${n + 1}';`).join(
    '\n',
);

/**
 * A long code block or an image opened beside the chat: a column on wide screens, the whole
 * screen on phones. Close goes back to the chat.
 */
const meta = preview.meta({
    title: 'AiChat/ChatArtifact',
    component: ChatArtifact,
    args: {
        artifact: { kind: 'code', title: 'php', language: 'php', code },
        onClose: fn(),
    },
    decorators: [
        (Story) => (
            <div className="flex h-[32rem]">
                <div className="flex-1" />
                <Story />
            </div>
        ),
    ],
});
export default meta;

/** Code, numbered, with Copy. */
export const Code = meta.story({
    play: async ({ canvas, args, userEvent }) => {
        await expect(
            canvas.getByRole('complementary', { name: 'Artifact' }),
        ).toBeVisible();
        await expect(
            canvas.getByRole('button', { name: 'Copy code' }),
        ).toBeVisible();
        await userEvent.click(canvas.getByRole('button', { name: 'Close' }));
        await expect(args.onClose).toHaveBeenCalledOnce();
    },
});

/** An image, with Download. */
export const Image = meta.story({
    args: { artifact: { kind: 'image', title: image.prompt, url: image.url } },
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('img', { name: image.prompt }),
        ).toBeVisible();
        await expect(
            canvas.getByRole('link', { name: 'Download image' }),
        ).toBeVisible();
    },
});
