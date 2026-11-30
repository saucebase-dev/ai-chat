import preview from '@/.storybook/preview';
import { expect } from 'storybook/test';
import { ChatUsageBar } from './ChatUsageBar';

/**
 * The month's messages, above the message box: nothing below 80% of the plan's allowance, a
 * muted bar from there (put away until next month with ✕), an orange one at the limit, which
 * stays. Upgrade appears when billing has a plans page.
 */
const meta = preview.meta({
    title: 'AiChat/ChatUsageBar',
    component: ChatUsageBar,
    args: { usage: { used: 40, limit: 50, upgrade_url: '/pricing' } },
    decorators: [
        (Story) => (
            <div className="mx-auto max-w-3xl p-6">
                <Story />
            </div>
        ),
    ],
    beforeEach: () => localStorage.removeItem('ai-chat:usage-dismissed'),
});
export default meta;

/** From 80%: the count, Upgrade, and ✕. */
export const Counting = meta.story({
    play: async ({ canvas, userEvent }) => {
        // It fades in: present at once, visible a moment later.
        await expect(
            canvas.getByText("You've used 40 of 50 messages this month."),
        ).toBeInTheDocument();
        await expect(
            canvas.getByRole('link', { name: 'Upgrade' }),
        ).toBeInTheDocument();
        await userEvent.click(canvas.getByRole('button', { name: 'Dismiss' }));
        await expect(canvas.queryByRole('status')).toBeNull();
    },
});

/** At the limit: orange, and no ✕. */
export const Reached = meta.story({
    args: { usage: { used: 50, limit: 50, upgrade_url: '/pricing' } },
    play: async ({ canvas }) => {
        await expect(
            canvas.getByText("You've used all 50 messages this month."),
        ).toBeInTheDocument();
        await expect(
            canvas.queryByRole('button', { name: 'Dismiss' }),
        ).toBeNull();
    },
});

/** No plans page to upgrade on: the count alone. */
export const WithoutUpgrade = meta.story({
    args: { usage: { used: 45, limit: 50, upgrade_url: null } },
    play: async ({ canvas }) => {
        await expect(
            canvas.queryByRole('link', { name: 'Upgrade' }),
        ).toBeNull();
    },
});

/** Under 80%: nothing. */
export const Quiet = meta.story({
    args: { usage: { used: 10, limit: 50, upgrade_url: '/pricing' } },
    play: async ({ canvas }) => {
        await expect(canvas.queryByRole('status')).toBeNull();
    },
});
