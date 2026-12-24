import { expect, test } from '@e2e/fixtures';
import { ask, chatMenu, helper, panel, togglePin } from '../helpers';

// The chat list: new chats join it, and each can be renamed, pinned, deleted or found.
test.describe('Chat list', () => {
    test.beforeEach(async ({ laravel, credentials, loginAs }) => {
        await laravel.config('ai-chat.test_mode', true);
        // The chat's own panel, also in an app that puts the list in its sidebar (the chat template).
        await laravel.config('ai-chat.sessions', 'page');
        await loginAs(credentials.user);
    });

    test('a new chat joins the list, marked as the open one', async ({
        page,
    }) => {
        await page.goto('/chat');
        await ask(page, 'Plan a trip');
        // The address can follow the reply.
        await expect(page).toHaveURL(/\/chat\/[^/]+$/);

        const id = page.url().split('/').pop()!;
        const item = panel(page).getByTestId(`chat-session-${id}`);
        await expect(item).toBeVisible();
        await expect(item).toHaveAttribute('data-active', 'true');

        // New chat starts over, and the list keeps the chat.
        await panel(page).getByTestId('new-chat').click();
        await expect(page).toHaveURL(/\/chat$/);
        await expect(page.getByTestId('chat-empty')).toBeVisible();
        await expect(item).toHaveAttribute('data-active', 'false');
    });

    test('a chat opens from the list with its messages', async ({
        page,
        laravel,
        credentials,
    }) => {
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'Weekend plans', 4],
        );
        await page.goto('/chat');

        await panel(page).getByTestId(`chat-session-${id}`).click();

        await expect(page).toHaveURL(new RegExp(`/chat/${id}$`));
        await expect(page.getByTestId('chat-message-user')).toHaveCount(2);
        await expect(page.getByTestId('chat-message-assistant')).toHaveCount(2);
    });

    test('a chat is renamed in place: Enter saves, Escape cancels', async ({
        page,
        laravel,
        credentials,
    }) => {
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'Untitled'],
        );
        await page.goto('/chat');
        const item = panel(page).getByTestId(`chat-session-${id}`);

        await chatMenu(page, id);
        await page.getByTestId('chat-rename').click();
        const field = page.getByTestId(`chat-rename-${id}`);
        await expect(field).toBeFocused();
        await field.fill('Ideas for May');
        await field.press('Escape');
        await expect(item).toHaveText('Untitled');

        await chatMenu(page, id);
        await page.getByTestId('chat-rename').click();
        await field.fill('Ideas for May');
        await field.press('Enter');
        await expect(item).toHaveText('Ideas for May');

        await page.reload();
        await expect(item).toHaveText('Ideas for May');
    });

    test('a pinned chat leads the list under Pinned, until unpinned', async ({
        page,
        laravel,
        credentials,
    }) => {
        const ids = await laravel.callFunction<string[]>(
            `${helper}::conversations`,
            [credentials.user.email, 3],
        );
        const oldest = ids[2];
        await page.goto('/chat');
        const sessions = panel(page).getByTestId('chat-sessions');

        await togglePin(page, oldest);

        await expect(sessions.getByText('Pinned')).toBeVisible();
        await expect(
            sessions.locator('[data-testid^="chat-session-"]').first(),
        ).toHaveText('Chat 3');

        await togglePin(page, oldest);
        await expect(sessions.getByText('Pinned')).toHaveCount(0);
        await expect(
            sessions.locator('[data-testid^="chat-session-"]').first(),
        ).toHaveText('Chat 1');
    });

    test('deleting the open chat asks first, then starts a new one', async ({
        page,
        laravel,
        credentials,
    }) => {
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'To delete', 2],
        );
        await page.goto(`/chat/${id}`);

        await chatMenu(page, id);
        await page.getByTestId('chat-delete').click();
        await expect(page.getByRole('alertdialog')).toContainText('To delete');
        await page.getByTestId('chat-delete-confirm').click();

        await expect(page).toHaveURL(/\/chat$/);
        await expect(panel(page).getByTestId(`chat-session-${id}`)).toHaveCount(
            0,
        );

        await page.goto(`/chat/${id}`);
        await expect(page.getByTestId('chat-message-user')).toHaveCount(0);
    });

    test('search finds chats by title, and says when none match', async ({
        page,
        laravel,
        credentials,
    }) => {
        await laravel.callFunction(`${helper}::conversations`, [
            credentials.user.email,
            3,
        ]);
        const tax = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'Tax questions'],
        );
        await page.goto('/chat');
        const search = panel(page).getByTestId('chat-search');
        const listed = panel(page).locator('[data-testid^="chat-session-"]');

        await search.fill('TAX');
        await expect(listed).toHaveCount(1);
        await expect(
            panel(page).getByTestId(`chat-session-${tax}`),
        ).toBeVisible();

        await search.fill('nothing like this');
        await expect(
            panel(page).getByTestId('chat-search-empty'),
        ).toBeVisible();

        await search.fill('');
        await expect(listed).toHaveCount(4);
    });

    test('Show more lists the older chats', async ({
        page,
        laravel,
        credentials,
    }) => {
        await laravel.callFunction(`${helper}::conversations`, [
            credentials.user.email,
            55,
        ]);
        await page.goto('/chat');
        const listed = panel(page).locator('[data-testid^="chat-session-"]');

        await expect(listed).toHaveCount(50);
        await panel(page).getByTestId('chat-sessions-more').click();
        await expect(listed).toHaveCount(55);
        await expect(panel(page).getByTestId('chat-sessions-more')).toHaveCount(
            0,
        );
    });
});
