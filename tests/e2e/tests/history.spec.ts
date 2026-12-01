import { expect, test } from '@e2e/fixtures';
import type { Page } from '@playwright/test';
import { ask, helper } from '../helpers';

const items = (page: Page) => page.locator('[data-slot=message-scroller-item]');
const viewport = (page: Page) =>
    page.locator('[data-slot=message-scroller-viewport]');
const topOf = (page: Page, text: string) =>
    items(page)
        .filter({ hasText: text })
        .first()
        .evaluate((element) => element.getBoundingClientRect().top);

// A long chat opens on its newest messages; older ones load above as the reader scrolls up.
test.describe('Chat history', () => {
    test.beforeEach(async ({ laravel, credentials, loginAs, page }) => {
        await laravel.config('ai-chat.test_mode', true);
        // The chat's own panel, also in an app that puts the list in its sidebar (the chat template).
        await laravel.config('ai-chat.sessions', 'page');
        await loginAs(credentials.user);
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'Long chat', 120],
        );
        // Room for another question: these 60 are over a free plan's monthly limit (the chat
        // template's allows 50). Without billing there is no limit.
        await laravel.callFunction(`${helper}::limitMessages`, [
            credentials.user.email,
            1000,
        ]);
        await page.goto(`/chat/${id}`);
    });

    test('opens at its end, on the newest 50', async ({ page }) => {
        await expect(items(page)).toHaveCount(50);
        await expect(items(page).first()).toContainText('Message 71 ');
        await expect(items(page).last()).toBeInViewport();
    });

    test('scrolling up loads older pages without moving what the reader sees', async ({
        page,
    }) => {
        await expect(items(page)).toHaveCount(50);
        await viewport(page).evaluate((element) => (element.scrollTop = 0));
        const before = await topOf(page, 'Message 71 ');

        await expect(items(page)).toHaveCount(100);
        // Give the scroller its frames, then check nothing slid away.
        await page.waitForTimeout(500);
        expect(
            Math.abs((await topOf(page, 'Message 71 ')) - before),
        ).toBeLessThan(40);

        await viewport(page).evaluate((element) => (element.scrollTop = 0));
        await expect(items(page)).toHaveCount(120);
        await expect(items(page).first()).toContainText('Message 1 ');
        await expect(page.getByTestId('chat-older')).toHaveCount(0);
    });

    test('a question after the loaded history goes at the end', async ({
        page,
    }) => {
        await viewport(page).evaluate((element) => (element.scrollTop = 0));
        await expect(items(page)).toHaveCount(100);

        await ask(page, 'One more');

        await expect(
            page.getByTestId('chat-message-user').last(),
        ).toContainText('One more');
        await expect(
            page.getByTestId('chat-message-user').last(),
        ).toBeInViewport();
        // The stored history loads into the model's context, so the reply comes.
        await expect(
            page.getByTestId('chat-message-assistant').last(),
        ).toContainText('running in test mode');
    });
});
