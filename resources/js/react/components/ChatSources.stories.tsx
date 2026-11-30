import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import { ChatSources } from './ChatSources';

/** The links a reply cited, under it: a numbered chip each, the full title and address on hover. */
const meta = preview.meta({
    title: 'AiChat/ChatSources',
    component: ChatSources,
    args: {
        sources: [
            {
                url: 'https://laravel.com/docs/13.x/releases',
                title: 'Release Notes - Laravel 13.x',
            },
            {
                url: 'https://www.laravel-news.com/laravel-13',
                title: 'Laravel 13 is now released',
            },
        ],
    },
    decorators: [
        (Story) => (
            <div className="max-w-xl p-6">
                <Story />
            </div>
        ),
    ],
});
export default meta;

/** Two sources, by host, `www.` dropped. */
export const Cited = meta.story({
    play: async ({ canvas }) => {
        await expect(
            canvas.getByRole('link', { name: /laravel\.com/ }),
        ).toHaveAttribute('target', '_blank');
        await expect(
            canvas.getByRole('link', { name: /laravel-news\.com/ }),
        ).toBeVisible();
    },
});

/** Nothing cited: nothing shown. */
export const None = meta.story({
    args: { sources: [] },
    play: async ({ canvasElement }) => {
        await expect(
            canvasElement.querySelector('[data-testid="chat-sources"]'),
        ).toBeNull();
    },
});
