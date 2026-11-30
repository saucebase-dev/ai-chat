import { expect, test } from '@e2e/fixtures';

test.describe('Chat', () => {
    // Off by default, as anywhere: each test turns test mode on, so the demo provider
    // answers and nothing reaches a paid API.
    test.beforeEach(async ({ laravel }) => {
        await laravel.config('ai-chat.test_mode', true);
    });

    test('a question gets a streamed reply and the chat its own URL', async ({
        page,
        credentials,
        loginAs,
    }) => {
        await loginAs(credentials.user);
        await page.goto('/chat');

        await page.getByTestId('chat-input').fill('Hello');
        await page.getByTestId('chat-send').click();

        await expect(page.getByTestId('chat-message-user')).toContainText(
            'Hello',
        );
        // The `reply` demo, the picker's default in test mode.
        await expect(page.getByTestId('chat-message-assistant')).toContainText(
            'running in test mode',
        );
        await expect(page).toHaveURL(/\/chat\/[0-9a-f-]{36}$/);
    });

    test('guests are sent to sign in', async ({ page }) => {
        await page.goto('/chat');

        await expect(page).toHaveURL(/\/auth\/login/);
    });
});
