import { expect, test } from '@e2e/fixtures';
import { ask, helper } from '../helpers';

// The month's messages against the plan's limit, with billing: a bar above the box from 80%,
// an orange one at the limit, which stays, and Send turned off.
test.describe('Chat limits', () => {
    test.beforeEach(async ({ laravel, credentials, loginAs }) => {
        // A plan of the user's own with 10 messages a month.
        const limited = await laravel.callFunction<boolean>(
            `${helper}::limitMessages`,
            [credentials.user.email, 10],
        );
        test.skip(!limited, 'Billing is not installed.');
        await laravel.config('ai-chat.test_mode', true);
        await loginAs(credentials.user);
    });

    test('from 80% a bar counts the month, and can be put away until next month', async ({
        page,
        laravel,
        credentials,
    }) => {
        // 7 questions this month.
        await laravel.callFunction(`${helper}::conversation`, [
            credentials.user.email,
            'Earlier',
            13,
        ]);
        await page.goto('/chat');
        await expect(page.getByTestId('chat-input')).toBeVisible();
        await expect(page.getByTestId('chat-usage')).toHaveCount(0);

        await ask(page, 'The eighth');

        const bar = page.getByTestId('chat-usage');
        await expect(bar).toContainText('8 of 10');
        await expect(bar.getByTestId('chat-upgrade')).toBeVisible();

        await bar.getByRole('button', { name: 'Dismiss' }).click();
        await expect(bar).toHaveCount(0);

        await page.reload();
        await expect(page.getByTestId('chat-message-user')).toHaveCount(1);
        await expect(page.getByTestId('chat-usage')).toHaveCount(0);
    });

    test('at the limit the bar stays, and nothing can be sent', async ({
        page,
        laravel,
        credentials,
    }) => {
        // 10 questions this month.
        await laravel.callFunction(`${helper}::conversation`, [
            credentials.user.email,
            'Earlier',
            19,
        ]);
        await page.goto('/chat');

        const bar = page.getByTestId('chat-usage');
        await expect(bar).toContainText('all 10');
        await expect(bar.getByRole('button', { name: 'Dismiss' })).toHaveCount(
            0,
        );

        await page.getByTestId('chat-input').fill('One too many');
        await expect(page.getByTestId('chat-send')).toBeDisabled();
        await page.getByTestId('chat-input').press('Enter');
        await expect(page.getByTestId('chat-input')).toHaveValue(
            'One too many',
        );
        await expect(page.getByTestId('chat-message-user')).toHaveCount(0);
    });
});
