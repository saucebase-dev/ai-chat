import { expect, test } from '@e2e/fixtures';
import { ask, helper } from '../helpers';

// The month's messages against the plan's limit, with billing: a bar above the box from 80%,
// an orange one at the limit, which stays, and Send turned off.
test.describe('Chat limits', () => {
    // The user's monthly limit: 10 from their own plan, or more when the app's free plan
    // allows more (the chat template's allows 50).
    let limit = 0;
    // Questions already asked: n questions are 2n - 1 stored messages, the last a question.
    const asked = (questions: number) => 2 * questions - 1;

    test.beforeEach(async ({ laravel, credentials, loginAs }) => {
        const limited = await laravel.callFunction<number | null>(
            `${helper}::limitMessages`,
            [credentials.user.email, 10],
        );
        test.skip(limited === null, 'Billing is not installed.');
        limit = limited ?? 0;
        await laravel.config('ai-chat.test_mode', true);
        // The chat's own panel, also in an app that puts the list in its sidebar (the chat template).
        await laravel.config('ai-chat.sessions', 'page');
        await loginAs(credentials.user);
    });

    test('from 80% a bar counts the month, and can be put away until next month', async ({
        page,
        laravel,
        credentials,
    }) => {
        // One question short of 80%, which the bar shows from.
        const shown = Math.ceil(limit * 0.8);
        await laravel.callFunction(`${helper}::conversation`, [
            credentials.user.email,
            'Earlier',
            asked(shown - 1),
        ]);
        await page.goto('/chat');
        await expect(page.getByTestId('chat-input')).toBeVisible();
        await expect(page.getByTestId('chat-usage')).toHaveCount(0);

        await ask(page, 'One more');

        const bar = page.getByTestId('chat-usage');
        await expect(bar).toContainText(`${shown} of ${limit}`);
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
        // Every question of the month.
        await laravel.callFunction(`${helper}::conversation`, [
            credentials.user.email,
            'Earlier',
            asked(limit),
        ]);
        await page.goto('/chat');

        const bar = page.getByTestId('chat-usage');
        await expect(bar).toContainText(`all ${limit}`);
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
