import { expect, test } from '@e2e/fixtures';
import type { Page } from '@playwright/test';
import { ask, helper, pickDemo } from '../helpers';

const viewport = (page: Page) =>
    page.locator('[data-slot=message-scroller-viewport]');
const scrollButton = (page: Page) =>
    page.locator('[data-slot=message-scroller-button][data-active="true"]');

// The view follows the reader, not the reply: a new question comes into view once, and
// while the end is out of view a button over it shows dots as the reply streams, then an arrow.
test.describe('Chat scrolling', () => {
    test.beforeEach(async ({ laravel, credentials, loginAs }) => {
        await laravel.config('ai-chat.test_mode', true);
        await loginAs(credentials.user);
    });

    test('no button while the end is in view', async ({ page }) => {
        await page.goto('/chat');
        await ask(page, 'Hello');

        await expect(scrollButton(page)).toHaveCount(0);
    });

    test('a question asked while scrolled up comes into view above the box', async ({
        page,
        laravel,
        credentials,
    }) => {
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'Scrolled', 30],
        );
        await page.goto(`/chat/${id}`);
        await viewport(page).evaluate((element) => (element.scrollTop = 0));

        await ask(page, 'Where did we get to?');

        await expect(
            page.getByTestId('chat-message-user').last(),
        ).toBeInViewport();
    });

    test('a long reply streams below with dots on the button, then an arrow that goes to the end', async ({
        page,
    }) => {
        await page.goto('/chat');
        await pickDemo(page, 'Long');
        await page.getByTestId('chat-input').fill('Tell me everything');
        await page.getByTestId('chat-send').click();

        // The reply outgrows the window and the view stays put: the dots show it is still coming.
        await expect(page.getByTestId('chat-dots')).toBeVisible({
            timeout: 30_000,
        });
        await expect(page.locator('[aria-busy="false"]')).toHaveCount(1, {
            timeout: 60_000,
        });
        await expect(page.getByTestId('chat-dots')).toHaveCount(0);
        await expect(scrollButton(page)).toBeVisible();

        await scrollButton(page).click();

        await expect(scrollButton(page)).toHaveCount(0);
        await expect(
            page.getByTestId('chat-message-assistant').last(),
        ).toBeInViewport();
    });
});
