import preview from '@/.storybook/preview';
import { expect, fn } from 'storybook/test';
import demo from '../../../demos/image.json';
import { imagesIn } from '../../lib/tools';
import { OpenArtifactContext } from './artifact';
import { ChatImage } from './ChatImage';

const open = fn();
const [image] = imagesIn(
    demo.messages.at(-1)!.parts as Parameters<typeof imagesIn>[0],
);

/** An image the assistant made: opens large in the side panel, or downloads. */
const meta = preview.meta({
    title: 'AiChat/ChatImage',
    component: ChatImage,
    args: { image },
    decorators: [
        (Story) => (
            <OpenArtifactContext.Provider value={open}>
                <div className="p-6">
                    <Story />
                </div>
            </OpenArtifactContext.Provider>
        ),
    ],
    beforeEach: () => {
        open.mockClear();
    },
});
export default meta;

/** With its prompt as the caption; a click opens it in the side panel. */
export const Generated = meta.story({
    play: async ({ canvas, userEvent }) => {
        await expect(canvas.getByText(image.prompt)).toBeVisible();
        await userEvent.click(
            canvas.getAllByRole('button', { name: 'Open image' })[0],
        );
        await expect(open).toHaveBeenCalledWith(
            expect.objectContaining({ kind: 'image', url: image.url }),
        );
    },
});
