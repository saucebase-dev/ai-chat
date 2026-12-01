import { expect, test } from '@e2e/fixtures';
import { helper, panel } from '../helpers';

// Where the chat list lives (`ai-chat.sessions`): the chat's own panel (`page`, the default)
// or the app sidebar (`sidebar`, a chat-first app).
test.describe('Chat layout', () => {
    test.beforeEach(async ({ laravel, credentials, loginAs }) => {
        await laravel.config('ai-chat.test_mode', true);
        // The chat's own panel, also in an app that puts the list in its sidebar (the chat template).
        await laravel.config('ai-chat.sessions', 'page');
        await loginAs(credentials.user);
    });

    test('the chat has its own panel, beside an app sidebar collapsed to its icons', async ({
        page,
    }) => {
        await page.goto('/chat');

        const appSidebar = page
            .locator('[data-slot="sidebar"][data-state]')
            .first();
        await expect(appSidebar).toHaveAttribute('data-state', 'collapsed');
        await expect(
            page.locator(
                '[data-sidebar="sidebar"] a[href$="/chat"][data-active="true"]',
            ),
        ).not.toHaveCount(0);
        await expect(appSidebar.getByTestId('chat-sessions')).toHaveCount(0);

        await expect(panel(page)).toBeVisible();
        await expect(panel(page).getByTestId('new-chat')).toBeVisible();
    });

    test('the panel resizes, and keeps its width', async ({ page }) => {
        await page.goto('/chat');
        const before = (await panel(page).boundingBox())!.width;

        const handle = (await panel(page)
            .getByTestId('sidebar-resize')
            .boundingBox())!;
        await page.mouse.move(handle.x + handle.width / 2, 400);
        await page.mouse.down();
        await page.mouse.move(handle.x + handle.width / 2 + 80, 400, {
            steps: 5,
        });
        await page.mouse.up();

        await expect
            .poll(async () => (await panel(page).boundingBox())!.width)
            .toBeGreaterThan(before + 70);
        const after = (await panel(page).boundingBox())!.width;

        await page.reload();
        await expect
            .poll(async () =>
                Math.round((await panel(page).boundingBox())!.width),
            )
            .toBe(Math.round(after));
    });

    test('on a phone the list opens from a Chats button, and closes once a chat is picked', async ({
        page,
        laravel,
        credentials,
    }) => {
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'Picked on a phone', 2],
        );
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto('/chat');

        await expect(panel(page)).toBeHidden();
        const sheet = page.getByRole('dialog');

        // It opens without focusing the search box, which would bring up the keyboard;
        // one Escape closes it.
        await page.getByTestId('chat-list-open').click();
        await expect(sheet).toBeVisible();
        await expect(sheet.getByTestId('chat-search')).toBeVisible();
        await expect(sheet.getByTestId('chat-search')).not.toBeFocused();
        await page.keyboard.press('Escape');
        await expect(sheet).toBeHidden();

        await page.getByTestId('chat-list-open').click();
        await sheet.getByTestId(`chat-session-${id}`).click();

        await expect(page).toHaveURL(new RegExp(`/chat/${id}$`));
        await expect(sheet).toBeHidden();
        await expect(page.getByTestId('chat-message-user')).toHaveCount(1);
    });

    test('a chat-first app keeps the list in the app sidebar, with no panel', async ({
        page,
        laravel,
        credentials,
    }) => {
        await laravel.config('ai-chat.sessions', 'sidebar');
        const id = await laravel.callFunction<string>(
            `${helper}::conversation`,
            [credentials.user.email, 'In the sidebar'],
        );

        await page.goto('/chat');

        await expect(panel(page)).toHaveCount(0);
        const appSidebar = page
            .locator('[data-slot="sidebar"][data-state]')
            .first();
        await expect(appSidebar.getByTestId('new-chat')).toBeVisible();
        await expect(
            appSidebar.getByTestId(`chat-session-${id}`),
        ).toBeVisible();
        // The app sidebar itself resizes on the chat.
        await expect(page.getByTestId('sidebar-resize')).toHaveCount(1);
    });
});

// WebMCP is beta and site-wide: off until an admin turns it on. One setting for everyone, so
// these run in order and put it back; no other spec looks at WebMCP.
test.describe('Chat WebMCP', () => {
    test.describe.configure({ mode: 'serial' });

    let was = false;

    test.beforeAll(async ({ laravel }) => {
        was = await laravel.callFunction<boolean>(`${helper}::webMcp`, [false]);
    });

    test.afterAll(async ({ laravel }) => {
        await laravel.callFunction(`${helper}::webMcp`, [was]);
    });

    test.beforeEach(async ({ laravel, credentials, loginAs }) => {
        await laravel.config('ai-chat.test_mode', true);
        // The chat's own panel, also in an app that puts the list in its sidebar (the chat template).
        await laravel.config('ai-chat.sessions', 'page');
        await loginAs(credentials.user);
    });

    test('off, the chat offers an agent nothing', async ({ page }) => {
        await page.goto('/chat');

        await expect(panel(page).getByTestId('new-chat')).toBeVisible();
        await expect(page.getByTestId('webmcp-menu')).toHaveCount(0);
    });

    test('on, the panel lists what the page offers an agent', async ({
        page,
        laravel,
    }) => {
        await laravel.callFunction(`${helper}::webMcp`, [true]);
        await page.goto('/chat');

        await panel(page).getByTestId('webmcp-trigger').click();

        const dialog = page.getByTestId('webmcp-panel');
        await expect(dialog).toBeVisible();
        await expect(
            dialog.locator('[data-testid^="webmcp-tool-"]'),
        ).not.toHaveCount(0);
        await expect(page.getByTestId('webmcp-prompt')).toContainText('/chat');
    });
});
